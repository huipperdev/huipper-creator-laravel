$ErrorActionPreference = "Stop"

$PgHome  = "C:\laragon\bin\postgresql\postgresql-17"
$PgData  = "C:\laragon\data\postgresql-17"
$RedisExe = "C:\laragon\bin\redis\redis-x64-5.0.14.1\redis-server.exe"
$MailpitExe = "C:\laragon\bin\mailpit\1.22.3\mailpit.exe"
$PhpExe  = "C:\laragon\bin\php\php-8.3.33-Win32-vs16-x64\php.exe"

Write-Host "== Checking Creator Platform Local Services ==" -ForegroundColor Cyan

# 1. PostgreSQL 17
if (Test-Path "$PgHome\bin\pg_ctl.exe") {
    $status = & "$PgHome\bin\pg_ctl.exe" -D $PgData status 2>&1
    if ($LASTEXITCODE -ne 0) {
        Write-Host "Starting PostgreSQL 17..." -ForegroundColor Yellow
        & "$PgHome\bin\pg_ctl.exe" -D $PgData -l "$PgData\postgres.log" start | Out-Null
        Start-Sleep -Seconds 2
    }
    $dbs = & "$PgHome\bin\psql.exe" -U postgres -t -A -c "SELECT datname FROM pg_database;"
    foreach ($db in @("creator_platform", "creator_platform_test")) {
        if ($dbs -notcontains $db) {
            Write-Host "Creating database: $db" -ForegroundColor Yellow
            & "$PgHome\bin\createdb.exe" -U postgres -E UTF8 $db
        }
    }
    Write-Host "[OK] PostgreSQL 17 running on 127.0.0.1:5432" -ForegroundColor Green
} else {
    throw "PostgreSQL 17 not found at $PgHome"
}

# 2. Redis
if (-not (Get-Process redis-server -ErrorAction SilentlyContinue)) {
    Start-Process -FilePath $RedisExe -WindowStyle Hidden
    Start-Sleep -Milliseconds 500
}
Write-Host "[OK] Redis running on 127.0.0.1:6379" -ForegroundColor Green

# 3. Mailpit
if (-not (Get-Process mailpit -ErrorAction SilentlyContinue)) {
    Start-Process -FilePath $MailpitExe -WindowStyle Hidden
    Start-Sleep -Milliseconds 500
}
Write-Host "[OK] Mailpit running on SMTP 127.0.0.1:1025 / UI http://127.0.0.1:8025" -ForegroundColor Green

# 4. PHP verification
$pdoCheck = & $PhpExe -m | Select-String "pdo_pgsql"
if (-not $pdoCheck) {
    throw "PHP pdo_pgsql extension is not enabled in Laragon PHP 8.3!"
}
Write-Host "[OK] PHP 8.3.33 with pdo_pgsql verified" -ForegroundColor Green
