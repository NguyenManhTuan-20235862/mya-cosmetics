# Test migration up/down on a temporary, uniquely named database only.
param([switch]$OrdersOnly, [switch]$CouponOnly)
$ErrorActionPreference = 'Stop'
$projectRoot = Split-Path -Parent $PSScriptRoot
$testDatabase = 'mya_schema_check_' + [Guid]::NewGuid().ToString('N')
$created = $false

function Invoke-DockerChecked {
    param([string[]]$DockerArguments)
    & docker @DockerArguments
    if ($LASTEXITCODE -ne 0) { throw "Docker check failed (exit $LASTEXITCODE)" }
}

Push-Location $projectRoot
try {
    Invoke-DockerChecked @('compose', 'exec', '-T', 'postgres', 'sh', '-c', 'createdb -U "$POSTGRES_USER" "$1"', 'sh', $testDatabase)
    $created = $true
    $phpBase = @('compose', 'run', '--rm', '--no-deps', '-e', "DB_DATABASE=$testDatabase", 'php', 'php', 'artisan')
    Invoke-DockerChecked ($phpBase + @('migrate', '--force'))
    Invoke-DockerChecked ($phpBase + @('db:seed', '--force'))
    if ($CouponOnly) {
        Invoke-DockerChecked @('compose', 'run', '--rm', '--no-deps', '-e', "DB_DATABASE=$testDatabase", 'php', 'php', 'tools/order-concurrency.php', 'coupon-race')
        Invoke-DockerChecked @('compose', 'run', '--rm', '--no-deps', '-e', "DB_DATABASE=$testDatabase", 'php', 'php', 'tools/database-audit.php')
        Write-Output 'PASS: last coupon slot shared by overlapping confirmations, audit clean.'
        return
    }
    if ($OrdersOnly) {
        Invoke-DockerChecked @('compose', 'run', '--rm', '--no-deps', '-e', "DB_DATABASE=$testDatabase", 'php', 'php', 'tools/order-concurrency.php')
        Invoke-DockerChecked @('compose', 'run', '--rm', '--no-deps', '-e', "DB_DATABASE=$testDatabase", 'php', 'php', 'tools/database-audit.php')
        Write-Output 'PASS: overlapping order confirmations and read-only audit in temporary DB.'
        return
    }
    # Four commerce migrations plus operation keys/settings; preserve catalog/auth.
    Invoke-DockerChecked ($phpBase + @('migrate:rollback', '--step=6', '--force'))
    Invoke-DockerChecked ($phpBase + @('migrate', '--force'))
    Invoke-DockerChecked @('compose', 'run', '--rm', '--no-deps', '-e', "DB_DATABASE=$testDatabase", 'php', 'php', 'tools/database-smoke.php')
    Invoke-DockerChecked @('compose', 'run', '--rm', '--no-deps', '-e', "DB_DATABASE=$testDatabase", 'php', 'php', 'tools/commerce-smoke.php')
    Invoke-DockerChecked @('compose', 'run', '--rm', '--no-deps', '-e', "DB_DATABASE=$testDatabase", 'php', 'php', 'tools/database-integrity.php')
    Invoke-DockerChecked @('compose', 'run', '--rm', '--no-deps', '-e', "DB_DATABASE=$testDatabase", 'php', 'php', 'tools/order-concurrency.php')
    Invoke-DockerChecked @('compose', 'run', '--rm', '--no-deps', '-e', "DB_DATABASE=$testDatabase", 'php', 'php', 'tools/database-audit.php')
    Write-Output 'PASS: migrations, rollback/reapply, constraints, deletion policies, atomicity, concurrent stock updates and read-only audit.'
} finally {
    if ($created) {
        # This exact database was created by this invocation; never drop the app DB.
        & docker compose exec -T postgres sh -c 'dropdb -U "$POSTGRES_USER" "$1"' sh $testDatabase
        if ($LASTEXITCODE -ne 0) { throw "Temporary database cleanup failed: $testDatabase" }
        Write-Output 'PASS: the temporary test database was removed.'
    }
    Pop-Location
}
