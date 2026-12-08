$ErrorActionPreference = "Stop"

$RootDir = Split-Path -Parent $PSScriptRoot
& "$PSScriptRoot\setup-env.ps1"

$PhpDir = "C:\laragon\bin\php\php-8.3.33-Win32-vs16-x64"
$env:PATH = "$PhpDir;C:\laragon\bin\composer;C:\laragon\bin\postgresql\postgresql-17\bin;$env:PATH"

Set-Location "$RootDir\apps\web"
Write-Host "Starting Laravel Web (8000), Queue Worker, Reverb, SSR, and Vite..." -ForegroundColor Cyan
& "$PhpDir\php.exe" artisan serve --host=127.0.0.1 --port=8000
