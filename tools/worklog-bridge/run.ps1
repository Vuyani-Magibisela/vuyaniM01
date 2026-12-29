param([Parameter(Mandatory=$true)][string]$NodePath)
$ErrorActionPreference = 'Stop'
$log = Join-Path $PSScriptRoot 'bridge.log'
if ((Test-Path -LiteralPath $log) -and (Get-Item -LiteralPath $log).Length -gt 5MB) {
    Move-Item -LiteralPath $log -Destination (Join-Path $PSScriptRoot 'bridge.previous.log') -Force
}
# Node writes retryable sync errors to stderr. Under 'Stop', Windows PowerShell
# turns the first one into a fatal error, ending the bridge and losing the message.
$ErrorActionPreference = 'Continue'
& $NodePath (Join-Path $PSScriptRoot 'bridge.mjs') --state $PSScriptRoot *>> $log
exit $LASTEXITCODE
