# DepGuard: first-time setup on Windows (setup.bat runs this script).
# Can be re-run; demo data is recreated each time.

$ErrorActionPreference = 'Continue'
Set-Location -Path $PSScriptRoot

$AdminPassword = 'admin123'

function Step([string]$title) {
    Write-Host ''
    Write-Host "==> $title" -ForegroundColor Cyan
}

function Run([string]$exe, [string[]]$arguments, [switch]$AllowFail) {
    & $exe @arguments
    if ($LASTEXITCODE -ne 0) {
        if ($AllowFail) {
            Write-Host "   (non-fatal) '$exe $($arguments -join ' ')' exited with code $LASTEXITCODE" -ForegroundColor Yellow
            return
        }
        Write-Host "ERROR: '$exe $($arguments -join ' ')' exited with code $LASTEXITCODE" -ForegroundColor Red
        exit $LASTEXITCODE
    }
}

Step 'Checking tools'
foreach ($tool in @('php', 'composer', 'npm')) {
    if (-not (Get-Command $tool -ErrorAction SilentlyContinue)) {
        Write-Host "'$tool' not found in PATH." -ForegroundColor Red
        exit 1
    }
}
$missing = @()
$loaded = (& php -m) -join "`n"
foreach ($ext in @('pdo_pgsql', 'intl', 'mbstring', 'openssl', 'curl', 'fileinfo')) {
    if ($loaded -notmatch "(?im)^$ext$") { $missing += $ext }
}
if ($missing.Count -gt 0) {
    Write-Host "PHP extensions not enabled in php.ini: $($missing -join ', ')" -ForegroundColor Red
    Write-Host "php.ini: $(& php -r 'echo php_ini_loaded_file();')"
    exit 1
}

if (Get-Command docker -ErrorAction SilentlyContinue) {
    Step 'docker compose up -d (PostgreSQL + Mailpit)'
    Run 'docker' @('compose', 'up', '-d') -AllowFail
} else {
    Write-Host 'docker not found - PostgreSQL must be running on 127.0.0.1:5432' -ForegroundColor Yellow
}

Step 'Waiting for PostgreSQL on 127.0.0.1:5432'
$ready = $false
for ($i = 0; $i -lt 30; $i++) {
    try {
        $client = New-Object System.Net.Sockets.TcpClient
        $client.Connect('127.0.0.1', 5432)
        $client.Close()
        $ready = $true
        break
    } catch {
        Start-Sleep -Seconds 2
    }
}
if (-not $ready) {
    Write-Host 'PostgreSQL is not reachable. Run: docker compose up -d' -ForegroundColor Red
    exit 1
}
Start-Sleep -Seconds 3  # the container may accept TCP before the DB is ready

Step 'Admin password hash -> .env.local'
$envLocal = Join-Path $PSScriptRoot '.env.local'
$hasHash = (Test-Path $envLocal) -and ((Get-Content $envLocal -Raw) -match "ADMIN_PASSWORD_HASH='\`$2")
if ($hasHash) {
    Write-Host '   .env.local already has a hash, skipping.'
} else {
    $hash = (& php -r 'echo password_hash($argv[1], PASSWORD_BCRYPT);' $AdminPassword | Out-String).Trim()
    if ($hash -notmatch '^\$2y\$') {
        Write-Host "Failed to generate hash: $hash" -ForegroundColor Red
        exit 1
    }
    $content = "###> app/admin ###`nADMIN_PASSWORD_HASH='$hash'`n###< app/admin ###`n"
    [System.IO.File]::WriteAllText($envLocal, $content, (New-Object System.Text.UTF8Encoding($false)))
    Write-Host "   Admin: admin / $AdminPassword"
}

Step 'composer install'
Run 'composer' @('install', '--no-interaction')

Step 'npm install'
Run 'npm' @('install')

Step 'npm run build'
Run 'npm' @('run', 'build')

Step 'Migrations'
Run 'php' @('bin/console', 'doctrine:migrations:migrate', '-n')

Step 'Demo data (fixtures)'
Run 'php' @('bin/console', 'doctrine:fixtures:load', '-n')

Step 'Scanning demo project via OSV.dev (needs internet)'
Run 'php' @('bin/console', 'app:projects:rescan', '--sync') -AllowFail

Write-Host ''
Write-Host 'Done. Now run start.bat' -ForegroundColor Green
Write-Host '  User:  demo@depguard.local / Demo-Pass-2026!'
Write-Host "  Admin (/admin/users): admin / $AdminPassword"
