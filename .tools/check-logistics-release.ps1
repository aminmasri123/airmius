param([string]$RunId, [switch]$Logs, [string]$Commit, [switch]$Cancel)
$ErrorActionPreference='Stop'
$credentialLines = "protocol=https`nhost=github.com`n`n" | git credential fill
$credentialMap = @{}
foreach ($line in $credentialLines) { if ($line -match '^([^=]+)=(.*)$') { $credentialMap[$matches[1]] = $matches[2] } }
if (-not $credentialMap.password) { throw 'No GitHub credential available' }
$headers = @{ Authorization = 'Bearer ' + $credentialMap.password; Accept = 'application/vnd.github+json' }
$base='https://api.github.com/repos/aminmasri123/airmius'
if ($Cancel) { Invoke-RestMethod "$base/actions/runs/$RunId/cancel" -Headers $headers -Method Post; Write-Output "Deployment cancelled before migration"; exit 0 }
if ($RunId) {
 $jobs=Invoke-RestMethod "$base/actions/runs/$RunId/jobs" -Headers $headers
 foreach($job in $jobs.jobs) { $job | Select-Object id,name,status,conclusion; $job.steps | Select-Object name,status,conclusion }
} else {
 $sha=if ($Commit) { $Commit } else { (git -C .tools/logistics-release rev-parse HEAD).Trim() }
 $runs=Invoke-RestMethod "$base/actions/runs?head_sha=$sha&per_page=20" -Headers $headers
 $runs.workflow_runs | Select-Object id,name,head_sha,status,conclusion,html_url | ConvertTo-Json
}


