param([ValidateSet('start', 'stop', 'restart', 'status')] [string]$Action = 'start')
$ErrorActionPreference = 'Stop'
$projectRoot = Split-Path $PSScriptRoot -Parent
$configPath = Join-Path $projectRoot 'infra/apache/local-https.conf'
$httpdPath = 'D:\xampp\apache\bin\httpd.exe'
if ($Action -eq 'status') {
    Get-NetTCPConnection -LocalAddress 127.0.0.1 -LocalPort 8443 -State Listen -ErrorAction SilentlyContinue
    exit
}
if ($Action -in @('stop', 'restart')) {
    $pidPath = 'D:\xampp\apache\logs\osint-local.pid'
    if (Test-Path -LiteralPath $pidPath) {
        $apacheProcessId = [int]([IO.File]::ReadAllText($pidPath).Trim())
        $apacheProcess = Get-CimInstance Win32_Process -Filter "ProcessId = $apacheProcessId"
        if ($apacheProcess) {
            $normalizedConfig = $configPath.Replace('\', '/').ToLowerInvariant()
            $normalizedCommand = $apacheProcess.CommandLine.Replace('\', '/').ToLowerInvariant()
            if ($apacheProcess.ExecutablePath -ine $httpdPath -or !$normalizedCommand.Contains($normalizedConfig)) {
                throw 'PID does not identify this project Apache instance; refusing to stop it.'
            }
            & taskkill.exe /PID $apacheProcessId /T /F | Out-Null
            if ($LASTEXITCODE -ne 0) { throw 'Unable to stop the project Apache process tree.' }
        }
        Remove-Item -LiteralPath $pidPath -ErrorAction SilentlyContinue
    }
    if ($Action -eq 'stop') { exit }
}
& $httpdPath -f $configPath -t
if ($LASTEXITCODE -ne 0) { throw 'Apache configuration check failed.' }
$listener = Get-NetTCPConnection -LocalAddress 127.0.0.1 -LocalPort 8443 -State Listen -ErrorAction SilentlyContinue
if (!$listener) { Start-Process -FilePath $httpdPath -ArgumentList @('-f', $configPath) -WindowStyle Hidden -WorkingDirectory 'D:\xampp\apache' }
Write-Output 'Local application: https://osint.test:8443'
