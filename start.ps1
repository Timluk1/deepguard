# DepGuard: web server + queue worker in separate windows (start.bat runs this script).
# start.bat -Dev also starts the Vite dev server with hot reload.

param([switch]$Dev)

Set-Location -Path $PSScriptRoot
$root = $PSScriptRoot

Start-Process powershell -ArgumentList @('-NoExit', '-Command', "Set-Location '$root'; `$host.UI.RawUI.WindowTitle = 'DepGuard web :8000'; php -S 127.0.0.1:8000 -t public")
Start-Process powershell -ArgumentList @('-NoExit', '-Command', "Set-Location '$root'; `$host.UI.RawUI.WindowTitle = 'DepGuard worker'; php bin/console messenger:consume async -vv")
if ($Dev) {
    Start-Process powershell -ArgumentList @('-NoExit', '-Command', "Set-Location '$root'; `$host.UI.RawUI.WindowTitle = 'DepGuard vite'; npm run dev")
}

Start-Sleep -Seconds 2
Start-Process 'http://127.0.0.1:8000/'
Start-Process 'http://localhost:8025/'

Write-Host 'Opened: http://127.0.0.1:8000/ (app) and http://localhost:8025/ (Mailpit).'
Write-Host 'To stop: close the "DepGuard web" and "DepGuard worker" windows.'
