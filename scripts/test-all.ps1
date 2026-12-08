$ErrorActionPreference = "Stop"

$RootDir = Split-Path -Parent $PSScriptRoot
& "$PSScriptRoot\setup-env.ps1"

$PhpExe = "C:\laragon\bin\php\php-8.3.33-Win32-vs16-x64\php.exe"
$FlutterBat = "C:\Users\Tanvir\develop\flutter\bin\flutter.bat"

Write-Host "`n== [1/3] Running Laravel Backend Unit & Feature Tests ==" -ForegroundColor Cyan
Set-Location "$RootDir\apps\web"
& $PhpExe artisan test
if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }

Write-Host "`n== [2/3] Running Frontend TypeScript & Production/SSR Build Checks ==" -ForegroundColor Cyan
npm run types
if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }
npm run build
if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }
npm run build:ssr
if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }

Write-Host "`n== [3/3] Running Flutter Analyze & Widget/Unit Tests ==" -ForegroundColor Cyan
Set-Location "$RootDir\apps\mobile"
& $FlutterBat analyze
if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }
& $FlutterBat test
if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }

Set-Location $RootDir
Write-Host "`nAll Backend, Web/SSR, and Flutter Mobile checks passed!" -ForegroundColor Green
