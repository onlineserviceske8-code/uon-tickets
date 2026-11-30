param(
    [string]$FtpHost = 'ftpupload.net',
    [string]$User = $env:PFH_FTP_USER,
    [string]$Password = $env:PFH_FTP_PASS,
    [string]$LocalDir = (Join-Path $PSScriptRoot 'profreehost-deploy'),
    [string]$RemoteDir = '/htdocs',
    [switch]$WhatIf
)

if (-not $User -or -not $Password) {
    throw "Set PFH_FTP_USER and PFH_FTP_PASS environment variables first."
}
if (-not (Test-Path $LocalDir)) {
    throw "Local folder not found: $LocalDir"
}

$files = Get-ChildItem -LiteralPath $LocalDir -Recurse -File -Force
Write-Host "Uploading $($files.Count) files from $LocalDir to ftp://$FtpHost$RemoteDir"

foreach ($file in $files) {
    $relative = [IO.Path]::GetRelativePath($LocalDir, $file.FullName).Replace('\', '/')
    $remotePath = $RemoteDir.TrimEnd('/') + '/' + $relative

    if ($WhatIf) {
        Write-Host "  would upload $relative -> $remotePath"
        continue
    }

    & curl.exe --silent --show-error --fail `
        --ftp-create-dirs --ftp-pasv `
        --connect-timeout 20 --max-time 180 `
        --user "${User}:${Password}" `
        --upload-file $file.FullName "ftp://${FtpHost}${remotePath}"

    if ($LASTEXITCODE -ne 0) {
        throw "Upload failed: $relative (curl exit $LASTEXITCODE)"
    }
    Write-Host "  uploaded $relative"
}

Write-Host "Done."
