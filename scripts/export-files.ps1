# Produce a reviewable snapshot containing full paths and complete source files.
$projectRoot = Split-Path -Parent $PSScriptRoot
$filePaths = & rg --files --hidden $projectRoot -g '!**/node_modules/**' -g '!**/vendor/**' -g '!**/.next/**' -g '!**/.git/**' -g '!**/.env' -g '!**/.env.local' -g '!**/*.tsbuildinfo' -g '!**/FILES.md' -g '!**/laravel.zip' -g '!**/storage/**' -g '!**/bootstrap/cache/**' -g '!**/public/css/**' -g '!**/public/js/**' -g '!**/public/fonts/**'
$snapshot = [System.Text.StringBuilder]::new()
$filePaths += Get-ChildItem -LiteralPath (Join-Path $projectRoot 'backend/storage') -Filter .gitignore -Recurse -Force | ForEach-Object { $_.FullName }
$filePaths += Join-Path $projectRoot 'backend/bootstrap/cache/.gitignore'
[void]$snapshot.AppendLine('# Scaffold — complete files')
[void]$snapshot.AppendLine('Local .env files and generated dependencies/assets are excluded; .env.example templates are included.')
foreach ($filePath in ($filePaths | Sort-Object)) {
    [void]$snapshot.AppendLine("`n## $filePath`n")
    [void]$snapshot.AppendLine('````')
    [void]$snapshot.AppendLine([System.IO.File]::ReadAllText($filePath))
    [void]$snapshot.AppendLine('````')
}
[System.IO.File]::WriteAllText((Join-Path $projectRoot 'FILES.md'), $snapshot.ToString())
Write-Output 'Created FILES.md (secrets excluded).'
