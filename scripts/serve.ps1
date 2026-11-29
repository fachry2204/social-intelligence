param([int]$Port = 8000)
$ErrorActionPreference = 'Stop'
$projectRoot = Split-Path $PSScriptRoot -Parent
$phpCommand = Get-Command php -ErrorAction SilentlyContinue
$phpBinary = if ($phpCommand) { $phpCommand.Source } elseif (Test-Path 'D:\xampp\php\php.exe') { 'D:\xampp\php\php.exe' } else { throw 'PHP 8.2+ is required.' }
Set-Location -LiteralPath $projectRoot
& $phpBinary artisan serve --host=127.0.0.1 --port=$Port
