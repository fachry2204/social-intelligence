# Run in your own PowerShell terminal. The secret is never printed or passed as an argument.
$ErrorActionPreference = 'Stop'
$projectRoot = Split-Path $PSScriptRoot -Parent
$envPath = Join-Path $projectRoot '.env'
$secureSecret = Read-Host 'Masukkan Meta App Secret (input disembunyikan)' -AsSecureString
$secretPointer = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($secureSecret)
try {
    $plainSecret = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($secretPointer)
    if ($plainSecret -notmatch '^[a-fA-F0-9]{32}$') { throw 'Format App Secret tidak sesuai: gunakan 32 karakter hexadecimal dari Meta.' }
    $content = [IO.File]::ReadAllText($envPath)
    if ($content -notmatch '(?m)^META_CLIENT_SECRET=') { throw 'META_CLIENT_SECRET belum tersedia di .env.' }
    $content = [regex]::Replace($content, '(?m)^META_CLIENT_SECRET=.*$', ('META_CLIENT_SECRET=' + $plainSecret))
    [IO.File]::WriteAllText($envPath, $content)
} finally {
    [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($secretPointer)
    $plainSecret = $null
    $content = $null
}
& D:\xampp\php\php.exe (Join-Path $projectRoot 'artisan') config:clear
Write-Output 'App Secret disimpan di .env lokal. Nilainya tidak ditampilkan.'
