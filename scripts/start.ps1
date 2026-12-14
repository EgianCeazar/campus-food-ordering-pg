<#
.SYNOPSIS
  Starts the Campus Food website on http://localhost:8000 (Windows).

.DESCRIPTION
  Finds php.exe (PATH, winget, C:\php or Laragon) and turns on the extensions
  the site needs (pdo_pgsql, mbstring, fileinfo) for this run only, so you do
  not have to edit php.ini. Press Ctrl+C to stop the site.

.EXAMPLE
  powershell -ExecutionPolicy Bypass -File scripts\start.ps1
.EXAMPLE
  powershell -ExecutionPolicy Bypass -File scripts\start.ps1 -Port 8080 -NoBrowser
#>
param(
    [int]$Port = 8000,
    [string]$PhpPath,
    [switch]$NoBrowser
)
$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot

function Find-Php {
    if ($PhpPath) { return $PhpPath }
    $cmd = Get-Command php -ErrorAction SilentlyContinue
    if ($cmd) { return $cmd.Source }
    $candidates = @(
        "$env:LOCALAPPDATA\Microsoft\WinGet\Packages\PHP.PHP.8*\php.exe",
        "$env:LOCALAPPDATA\Microsoft\WinGet\Links\php.exe",
        'C:\php\php.exe',
        'C:\laragon\bin\php\php-8*\php.exe',
        'C:\xampp\php\php.exe'
    )
    foreach ($pattern in $candidates) {
        $hit = Get-ChildItem $pattern -ErrorAction SilentlyContinue | Sort-Object FullName -Descending | Select-Object -First 1
        if ($hit) { return $hit.FullName }
    }
    return $null
}

$php = Find-Php
if (-not $php) {
    Write-Host 'Could not find php.exe.' -ForegroundColor Red
    Write-Host 'Install PHP 8.1 or newer (see README), or pass its path:  -PhpPath "C:\path\to\php.exe"'
    exit 1
}
# winget puts a link on PATH; the extensions live next to the real php.exe.
$item = Get-Item $php
if ($item.LinkType -and $item.Target) { $php = @($item.Target)[0] }

if (-not (Test-Path (Join-Path $root 'web\config.php'))) {
    Write-Host 'web\config.php is missing. Run scripts\setup.ps1 first.' -ForegroundColor Red
    exit 1
}

$phpArgs = @()
$ext = Join-Path (Split-Path -Parent $php) 'ext'
if (Test-Path $ext) { $phpArgs += @('-d', "extension_dir=$ext") }
$loaded = & $php @phpArgs -m 2>$null
foreach ($name in 'pdo_pgsql', 'mbstring', 'fileinfo') {
    if ($loaded -notcontains $name) { $phpArgs += @('-d', "extension=$name") }
}
$phpArgs += @('-d', 'upload_max_filesize=4M', '-d', 'post_max_size=8M')

$version = & $php @phpArgs -r 'echo PHP_VERSION;'
Write-Host "Using PHP $version at $php"
Write-Host "Campus Food is running at http://localhost:$Port  (Ctrl+C to stop)" -ForegroundColor Green

if (-not $NoBrowser) {
    Start-Job -ScriptBlock { param($u) Start-Sleep -Seconds 1; Start-Process $u } -ArgumentList "http://localhost:$Port" | Out-Null
}
& $php @phpArgs -S "localhost:$Port" -t (Join-Path $root 'web\public') (Join-Path $root 'web\router.php')
