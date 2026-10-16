# Disposable production images/services only. Never loads the project's .env or app volumes.
param([ValidateRange(3, 10)][int]$Samples = 10, [ValidateRange(0, 300)][int]$BrowserSeconds = 0)
$ErrorActionPreference = 'Stop'
$projectRoot = Split-Path -Parent $PSScriptRoot
$suffix = [Guid]::NewGuid().ToString('N').Substring(0, 12)
$project = 'mya-performance-' + $suffix
$temporaryRoot = Join-Path ([IO.Path]::GetTempPath()) $project
$composePath = Join-Path $temporaryRoot 'compose.json'
$emptyEnvPath = Join-Path $temporaryRoot 'empty.env'
$started = $false
function New-TestSecret { [Convert]::ToHexString([Security.Cryptography.RandomNumberGenerator]::GetBytes(24)).ToLowerInvariant() }
function Get-FreePort {
    $listener = [Net.Sockets.TcpListener]::new([Net.IPAddress]::Loopback, 0)
    $listener.Start()
    try { $listener.LocalEndpoint.Port } finally { $listener.Stop() }
}
function Invoke-Stack {
    param([string[]]$DockerArguments)
    & docker compose --project-name $project --env-file $emptyEnvPath --file $composePath @DockerArguments
    if ($LASTEXITCODE -ne 0) { throw "Isolated performance command failed (exit $LASTEXITCODE)." }
}
$apiPort = Get-FreePort; $frontendPort = Get-FreePort; $storagePort = Get-FreePort
$databasePassword = New-TestSecret; $redisPassword = New-TestSecret; $storagePassword = New-TestSecret
$backendEnvironment = @{
    APP_NAME = $project; APP_ENV = 'local'; APP_DEBUG = 'false'
    APP_KEY = 'base64:' + [Convert]::ToBase64String([Security.Cryptography.RandomNumberGenerator]::GetBytes(32))
    APP_URL = "http://127.0.0.1:$apiPort"; FRONTEND_URL = "http://127.0.0.1:$frontendPort"
    DB_CONNECTION = 'pgsql'; DB_HOST = 'postgres'; DB_DATABASE = 'mya_performance_' + $suffix
    DB_USERNAME = 'performance'; DB_PASSWORD = $databasePassword
    REDIS_HOST = 'redis'; REDIS_PASSWORD = $redisPassword; REDIS_PREFIX = $project + '_'
    CACHE_STORE = 'redis'; SESSION_DRIVER = 'redis'; QUEUE_CONNECTION = 'redis'; LOG_CHANNEL = 'stderr'
    SESSION_SECURE_COOKIE = 'false'; MAIL_MAILER = 'array'; ADMIN_EMAIL = 'performance@example.test'
    ADMIN_NAME = 'Performance fixture'; ADMIN_PASSWORD = New-TestSecret
    SANCTUM_STATEFUL_DOMAINS = "localhost:3000,127.0.0.1:$frontendPort,nginx"
    CORS_ALLOWED_ORIGINS = "http://localhost:3000,http://127.0.0.1:$frontendPort"
    AWS_ACCESS_KEY_ID = 'performance'; AWS_SECRET_ACCESS_KEY = $storagePassword
    AWS_BUCKET = 'performance'; AWS_EXPORT_BUCKET = 'performance-exports'; AWS_DEFAULT_REGION = 'us-east-1'
    AWS_ENDPOINT = 'http://minio:9000'; AWS_URL = "http://127.0.0.1:$storagePort/performance"
    AWS_USE_PATH_STYLE_ENDPOINT = 'true'
}
$config = @{
    services = @{
        postgres = @{image = 'postgres:16.10-alpine'; environment = @{POSTGRES_DB = $backendEnvironment.DB_DATABASE; POSTGRES_USER = 'performance'; POSTGRES_PASSWORD = $databasePassword}; volumes = @('pgdata:/var/lib/postgresql/data'); healthcheck = @{test = @('CMD-SHELL', 'pg_isready -U performance'); interval = '2s'; timeout = '3s'; retries = 30}}
        redis = @{image = 'redis:7.4.6-alpine'; command = @('redis-server', '--requirepass', $redisPassword); volumes = @('redisdata:/data')}
        minio = @{image = 'mya-minio:2025.04.22'; environment = @{MINIO_ROOT_USER = 'performance'; MINIO_ROOT_PASSWORD = $storagePassword}; command = @('server', '/data'); volumes = @('miniodata:/data'); ports = @("127.0.0.1:${storagePort}:9000"); healthcheck = @{test = @('CMD', 'wget', '--spider', '-q', 'http://localhost:9000/minio/health/live'); interval = '2s'; timeout = '3s'; retries = 30}}
        php = @{image = "${project}-php:check"; build = @{context = $projectRoot; dockerfile = 'docker/php/Dockerfile'; target = 'prod'}; environment = $backendEnvironment; depends_on = @{postgres = @{condition = 'service_healthy'}; minio = @{condition = 'service_healthy'}; redis = @{condition = 'service_started'}}}
        nginx = @{image = "${project}-nginx:check"; build = @{context = $projectRoot; dockerfile = 'docker/nginx/Dockerfile'; additional_contexts = @{backend_assets = 'service:php'}}; ports = @("127.0.0.1:${apiPort}:80"); depends_on = @('php')}
        frontend = @{image = "${project}-frontend:check"; build = @{context = $projectRoot; dockerfile = 'docker/frontend/Dockerfile'; target = 'prod'; args = @{NEXT_PUBLIC_API_URL = "http://127.0.0.1:$apiPort/api/v1"; NEXT_PUBLIC_STORAGE_URL = "http://127.0.0.1:$storagePort/performance"; STORAGE_INTERNAL_URL = 'http://minio:9000/performance'}}; environment = @{API_URL = 'http://nginx/api/v1'; NEXT_PUBLIC_STORAGE_URL = "http://127.0.0.1:$storagePort/performance"; STORAGE_INTERNAL_URL = 'http://minio:9000/performance'; STOREFRONT_MODE = 'live'}; ports = @("127.0.0.1:${frontendPort}:3000"); depends_on = @('nginx')}
    }
    volumes = @{pgdata = @{}; redisdata = @{}; miniodata = @{}}
}
try {
    New-Item -ItemType Directory -Path $temporaryRoot | Out-Null
    [IO.File]::WriteAllText($emptyEnvPath, '')
    $config | ConvertTo-Json -Depth 20 | Set-Content -LiteralPath $composePath -Encoding utf8
    Invoke-Stack @('config', '--quiet')
    Invoke-Stack @('build', 'php', 'nginx', 'frontend')
    $started = $true
    Invoke-Stack @('up', '-d', '--wait')
    Invoke-Stack @('exec', '-T', 'php', 'php', 'artisan', 'migrate', '--force')
    # Only this invocation's new database receives the existing admin fixture seeder.
    Invoke-Stack @('exec', '-T', 'php', 'php', 'artisan', 'db:seed', '--force')
    Invoke-Stack @('exec', '-T', 'php', 'php', 'artisan', 'storage:initialize')
    foreach ($check in @('storefront-http-smoke.php', 'storefront-session-smoke.php', 'storefront-smoke.php', 'performance-smoke.php', 'reports-smoke.php', 'admin-page-smoke.php')) {
        # Laravel's standalone exception handler can render an error yet exit 0.
        # Reaching the marker proves the included script completed without an uncaught error.
        $checkCode = 'require $argv[1]; echo PHP_EOL."PERFORMANCE_CHECK_COMPLETE".PHP_EOL;'
        $checkOutput = & docker compose --project-name $project --env-file $emptyEnvPath --file $composePath exec -T php php -r $checkCode "tools/$check" 2>&1
        $checkExit = $LASTEXITCODE
        $checkOutput | ForEach-Object { Write-Output $_.ToString() }
        # admin-page-smoke deliberately exits after its own success/failure cleanup.
        $completion = if ($check -eq 'admin-page-smoke.php') { '^PASS: CLI Blade cache then authenticated HTTP /admin rendered 200 through nginx/FPM\.$' } else { '^PERFORMANCE_CHECK_COMPLETE$' }
        if ($checkExit -ne 0 -or !($checkOutput -match $completion)) { throw "Integration check did not complete: $check" }
    }
    Invoke-Stack @('exec', '-T', 'php', 'php', 'tools/performance-profile.php', '--scale')
    Invoke-Stack @('exec', '-T', '-e', 'APP_ENV=production', 'php', 'php', 'artisan', 'optimize')
    # The scale dataset and public fixture remain only in this disposable database.
    $benchmark = Get-Content -LiteralPath (Join-Path $projectRoot 'frontend/tools/performance-http.mjs') -Raw
    $benchmark | & docker compose --project-name $project --env-file $emptyEnvPath --file $composePath exec -T -e "PERFORMANCE_SAMPLES=$Samples" frontend node --input-type=module
    if ($LASTEXITCODE -ne 0) { throw 'HTTP performance benchmark failed.' }
    if ($BrowserSeconds -gt 0) {
        Write-Output "BROWSER_FRONTEND=http://127.0.0.1:$frontendPort/"
        Write-Output "BROWSER_API=http://127.0.0.1:$apiPort/api/v1"
        Write-Output "Disposable browser window: $BrowserSeconds seconds; no real customer data."
        for ($remaining = $BrowserSeconds; $remaining -gt 0; $remaining -= 10) { Start-Sleep -Seconds ([Math]::Min(10, $remaining)) }
    }
    Write-Output 'PASS: isolated production performance and selected regressions.'
} finally {
    if ($started) {
        # Strictly the random project created above; no reference to local Compose/volumes.
        if ($project -notmatch '^mya-performance-[a-f0-9]{12}$') { throw 'Cleanup scope rejected.' }
        & docker compose --project-name $project --env-file $emptyEnvPath --file $composePath down --volumes --remove-orphans
        if ($LASTEXITCODE -ne 0) { throw "Isolated stack cleanup failed: $project" }
    }
    foreach ($image in @("${project}-php:check", "${project}-nginx:check", "${project}-frontend:check")) {
        & docker image inspect $image --format '{{.Id}}' 2>$null | Out-Null
        if ($LASTEXITCODE -eq 0) { & docker image rm $image | Out-Null }
    }
    $resolvedTemporary = [IO.Path]::GetFullPath($temporaryRoot)
    $expectedParent = [IO.Path]::GetFullPath([IO.Path]::GetTempPath()).TrimEnd('\', '/') + [IO.Path]::DirectorySeparatorChar
    if (!$resolvedTemporary.StartsWith($expectedParent, [StringComparison]::OrdinalIgnoreCase) -or (Split-Path $resolvedTemporary -Leaf) -ne $project) { throw 'Temporary file cleanup scope rejected.' }
    if (Test-Path -LiteralPath $resolvedTemporary) { Remove-Item -LiteralPath $resolvedTemporary -Recurse -Force }
}
