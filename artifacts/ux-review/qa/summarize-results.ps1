$ErrorActionPreference = 'Stop'
$qa = $PSScriptRoot
$runs = @('backend-full','backend-recheck')
$caseResults = @{}
$summaries = @()
foreach ($run in $runs) {
    [xml]$xml = Get-Content (Join-Path $qa "$run.xml") -Raw
    $top = $xml.testsuites.testsuite
    $summaries += [pscustomobject]@{ run=$run; tests=$top.tests; assertions=$top.assertions; errors=$top.errors; failures=$top.failures; skipped=$top.skipped; seconds=$top.time }
    foreach ($case in $xml.SelectNodes('//testcase')) {
        $status = if ($null -ne $case.SelectSingleNode('error')) { 'error' } elseif ($null -ne $case.SelectSingleNode('failure')) { 'failure' } elseif ($null -ne $case.SelectSingleNode('skipped')) { 'skipped' } else { 'passed' }
        $detail = if ($case.error) { $case.error.InnerText } elseif ($case.failure) { $case.failure.InnerText } elseif ($case.skipped) { $case.skipped.InnerText } else { '' }
        $key = "$($case.class)::$($case.name)"
        $caseResults[$key] = [pscustomobject]@{ test=$key; class=$case.class; file=($case.file -replace '^.*[\\/]sandbox[\\/]','' -replace '\\','/'); status=$status; run=$run; detail=$detail }
    }
}
$summaries | ConvertTo-Json -Depth 8 | Set-Content (Join-Path $qa 'run-summary.json')
$caseResults.Values | Sort-Object test | ConvertTo-Json -Depth 8 | Set-Content (Join-Path $qa 'test-results.json')
$caseResults.Values | Where-Object status -ne 'passed' | Sort-Object test | ConvertTo-Json -Depth 8 | Set-Content (Join-Path $qa 'remaining-results.json')
$summary = $caseResults.Values | Group-Object status | Select-Object Name,Count
$summary | Format-Table
$summaries | Format-Table
