[CmdletBinding(DefaultParameterSetName = 'Edition')]
param(
    [Parameter(Mandatory, ParameterSetName = 'Edition')]
    [string]$Report,

    [Parameter(Mandatory, ParameterSetName = 'Archive')]
    [string]$ArchiveDirectory,

    [Parameter(Mandatory, ParameterSetName = 'Setup')]
    [switch]$Setup
)

$ErrorActionPreference = 'Stop'
$endpoint = 'https://www.vuyanimagibisela.co.za/public/recapupload/index'
$keyPath = Join-Path $env:LOCALAPPDATA 'workLOG\recap-upload.dpapi'

if ($Setup) {
    $secret = Read-Host 'Paste the key from Morning Recap > Publishing setup' -AsSecureString
    $keyText = [pscredential]::new('recap-upload', $secret).GetNetworkCredential().Password
    if ($keyText -cnotmatch '^[a-f0-9]{64}$') {
        throw 'The recap upload key must contain 64 lowercase hexadecimal characters.'
    }
    New-Item -ItemType Directory -Path (Split-Path -Parent $keyPath) -Force | Out-Null
    ConvertFrom-SecureString -SecureString $secret | Set-Content -LiteralPath $keyPath -Encoding ascii
    Write-Output 'The recap upload key is saved for your Windows account.'
    return
}

if (-not (Test-Path -LiteralPath $keyPath -PathType Leaf)) {
    throw 'The recap upload key is missing. Connect it with publish-recap.ps1 -Setup.'
}
$secret = (Get-Content -Raw -LiteralPath $keyPath).Trim() | ConvertTo-SecureString
$keyText = [pscredential]::new('recap-upload', $secret).GetNetworkCredential().Password
if ($keyText -cnotmatch '^[a-f0-9]{64}$') {
    throw 'The saved recap upload key is invalid.'
}

$files = if ($ArchiveDirectory) {
    @(Get-ChildItem -LiteralPath $ArchiveDirectory -File -Filter 'worklog-recap-????-??-??.html' | Sort-Object Name)
} else {
    @(Get-Item -LiteralPath $Report)
}
if (-not $files) {
    throw 'No recap editions were found.'
}

foreach ($file in $files) {
    if ($file.PSIsContainer -or $file.Name -cnotmatch '^worklog-recap-(\d{4}-\d{2}-\d{2})\.html$') {
        throw 'Expected a workLOG recap with a YYYY-MM-DD date in its filename.'
    }
    $date = $Matches[1]
    $payload = @{
        date = $date
        html = Get-Content -Raw -Encoding utf8 -LiteralPath $file.FullName
    } | ConvertTo-Json -Compress
    $reply = Invoke-RestMethod -Uri $endpoint -Method Post -MaximumRedirection 0 -TimeoutSec 30 `
        -Headers @{ Authorization = "Bearer $keyText" } -ContentType 'application/json; charset=utf-8' `
        -Body ([Text.Encoding]::UTF8.GetBytes($payload))
    if ($reply.ok -ne $true -or $reply.date -cne $date) {
        throw "The website did not confirm that it saved the $date recap."
    }
    Write-Output "Published the $date recap."
}
