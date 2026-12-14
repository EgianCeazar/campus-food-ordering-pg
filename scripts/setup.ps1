<#
.SYNOPSIS
  Builds the campus_food schema in a local PostgreSQL and writes web/config.php (Windows).

.DESCRIPTION
  For a cloud database (Supabase) use docs/DEPLOY.md instead.
  1. Finds psql.exe (PATH or the PostgreSQL installer's folder).
  2. Runs campus_food.sql as the database owner. WARNING: this drops and
     re-creates the campus_food schema, so any orders you made are lost.
  3. Gives the four roles (app_web, app_report, dba_admin, dba_backup) new
     random passwords. (campus_food.sql creates them without a password.)
  4. Writes web/config.php with the app_web password (an old one is kept as
     config.php.bak) and the other three to db-accounts.local.txt (git ignores it).
  psql asks for the owner's password once.

.EXAMPLE
  powershell -ExecutionPolicy Bypass -File scripts\setup.ps1
.EXAMPLE
  powershell -ExecutionPolicy Bypass -File scripts\setup.ps1 -Port 5433 -User postgres
#>
param(
    [string]$DbHost = '127.0.0.1',
    [int]$Port = 5432,
    [string]$User = 'postgres',
    [string]$Database = 'postgres',
    [string]$PsqlPath
)
$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot

function Find-Psql {
    if ($PsqlPath) { return $PsqlPath }
    $cmd = Get-Command psql -ErrorAction SilentlyContinue
    if ($cmd) { return $cmd.Source }
    $hit = Get-ChildItem "$env:ProgramFiles\PostgreSQL\*\bin\psql.exe" -ErrorAction SilentlyContinue |
        Sort-Object { [int]($_.Directory.Parent.Name -replace '\D', '') } -Descending | Select-Object -First 1
    if ($hit) { return $hit.FullName }
    return $null
}

$psql = Find-Psql
if (-not $psql) {
    Write-Host 'Could not find psql.exe.' -ForegroundColor Red
    Write-Host 'Install PostgreSQL 15 or newer (see docs/SETUP.md), or pass its path:  -PsqlPath "C:\path\to\psql.exe"'
    exit 1
}
Write-Host "Using $psql"

# Random passwords: letters and digits only, so they need no quoting anywhere.
function New-Password {
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789'
    $bytes = New-Object byte[] 24
    [System.Security.Cryptography.RandomNumberGenerator]::Create().GetBytes($bytes)
    -join ($bytes | ForEach-Object { $chars[$_ % $chars.Length] })
}
$roles = [ordered]@{ app_web = New-Password; app_report = New-Password; dba_admin = New-Password; dba_backup = New-Password }
$alter = ($roles.Keys | ForEach-Object { "ALTER ROLE $_ PASSWORD '$($roles[$_])';" }) -join ' '

Write-Host "Enter the PostgreSQL password for '$User' when asked." -ForegroundColor Cyan
Write-Host 'Building the campus_food schema (about 5 seconds)...'
& $psql -h $DbHost -p $Port -U $User -d $Database -X -q -v ON_ERROR_STOP=1 `
    -f (Join-Path $root 'campus_food.sql') -c $alter
if ($LASTEXITCODE -ne 0) {
    Write-Host 'PostgreSQL reported an error (see above). Nothing was changed in web/config.php.' -ForegroundColor Red
    exit $LASTEXITCODE
}

# web/config.php from the sample, with this server and the new password.
$config = Join-Path $root 'web\config.php'
if (Test-Path $config) { Copy-Item $config "$config.bak" -Force }
$text = [IO.File]::ReadAllText((Join-Path $root 'web\config.sample.php'))
$text = $text.Replace("'host'     => '127.0.0.1'", "'host'     => '$DbHost'")
$text = $text -replace "'port'\s*=>\s*\d+", "'port'     => $Port"
$text = $text.Replace("'name'     => 'postgres'", "'name'     => '$Database'")
$text = $text.Replace("'password' => 'CHANGE_ME'", "'password' => '$($roles.app_web)'")
[IO.File]::WriteAllText($config, $text, (New-Object Text.UTF8Encoding $false))

# The other three roles are for the DBA demos (reports, backups, admin work).
$lines = @('# PostgreSQL role passwords made by scripts/setup.ps1. Keep this file private.')
$lines += $roles.Keys | Where-Object { $_ -ne 'app_web' } | ForEach-Object { "$_  $($roles[$_])" }
[IO.File]::WriteAllLines((Join-Path $root 'db-accounts.local.txt'), $lines)

Write-Host ''
Write-Host 'Done. The database is ready and web\config.php is written.' -ForegroundColor Green
Write-Host 'Passwords for app_report, dba_admin and dba_backup are in db-accounts.local.txt.'
Write-Host 'Start the site with:  powershell -ExecutionPolicy Bypass -File scripts\start.ps1'
