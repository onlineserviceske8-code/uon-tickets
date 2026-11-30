Add-Type -AssemblyName System.IO.Compression.FileSystem

$src = (Resolve-Path 'profreehost-deploy').Path
$zipPath = Join-Path (Get-Location) 'profreehost-deploy.zip'
if (Test-Path $zipPath) { Remove-Item $zipPath -Force }

$zip = [IO.Compression.ZipFile]::Open($zipPath, [IO.Compression.ZipArchiveMode]::Create)
foreach ($f in Get-ChildItem -LiteralPath $src -Recurse -File -Force) {
    $rel = [IO.Path]::GetRelativePath($src, $f.FullName).Replace('\', '/')
    $entry = $zip.CreateEntry($rel, [IO.Compression.CompressionLevel]::Optimal)
    $stream = $entry.Open()
    $bytes = [IO.File]::ReadAllBytes($f.FullName)
    $stream.Write($bytes, 0, $bytes.Length)
    $stream.Dispose()
}
$zip.Dispose()

$z = [IO.Compression.ZipFile]::OpenRead($zipPath)
Write-Host "entries=$($z.Entries.Count) size=$((Get-Item $zipPath).Length)"
$z.Entries | Where-Object { $_.FullName -like '*htaccess*' -or $_.FullName -eq 'api/index.php' -or $_.FullName -eq 'index.html' } | ForEach-Object { Write-Host $_.FullName }
$z.Dispose()
