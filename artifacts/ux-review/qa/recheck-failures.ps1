$ErrorActionPreference = 'Stop'
$qa = $PSScriptRoot
Set-Location (Join-Path $qa 'sandbox')
if (!(Test-Path (Join-Path $qa 'backend-full.xml'))) { throw 'Full run must finish first.' }
[xml]$results = Get-Content (Join-Path $qa 'backend-full.xml') -Raw
$failed = @($results.SelectNodes('//testcase[failure or error]'))
$classes = @($failed | ForEach-Object { $_.class } | Sort-Object -Unique)
$filter = ($classes | ForEach-Object { [regex]::Escape($_) }) -join '|'
$classes | Set-Content (Join-Path $qa 'rechecked-classes.txt')
$env:AIRMIUS_TEST_FRONTEND_BUILD_DIR = Join-Path $qa 'web-build'
$env:TMP = Join-Path $qa 'sandbox/storage/framework/qa-temp'
$env:TEMP = $env:TMP
php -c ../php.ini vendor/phpunit/phpunit/phpunit --filter $filter --log-junit ../backend-recheck.xml --do-not-cache-result *> ../backend-recheck.log
$testExit = $LASTEXITCODE
"Recheck exit: $testExit" | Set-Content (Join-Path $qa 'backend-recheck-exit.txt')
exit $testExit
