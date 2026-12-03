<#
    ReMarket demo launcher
    Order: Apache -> MySQL -> tunnel -> update config -> push -> verify
    Usage: double-click start-demo.cmd in the repo root
#>

$ErrorActionPreference = 'Stop'

$root        = Split-Path -Parent $PSScriptRoot
$cloudflared = Join-Path $root '.work\cloudflared.exe'
$configPath  = Join-Path $root 'runtime-config.json'
$apacheExe   = 'C:\xampp\apache\bin\httpd.exe'
$mysqldExe   = 'C:\xampp\mysql\bin\mysqld.exe'
$mysqlAdmin  = 'C:\xampp\mysql\bin\mysqladmin.exe'
$myIni       = 'C:\xampp\mysql\bin\my.ini'

function Write-Step([string]$Text) {
    Write-Host ''
    Write-Host "==> $Text" -ForegroundColor Cyan
}

function Test-PortOpen([int]$Port) {
    $client = New-Object System.Net.Sockets.TcpClient
    try {
        $client.Connect('127.0.0.1', $Port)
        return $true
    } catch {
        return $false
    } finally {
        $client.Close()
    }
}

function Test-MySqlAlive {
    $output = & $mysqlAdmin -u root ping 2>&1
    return (($output -join ' ') -match 'alive')
}

function Get-ApiBaseFromConfig {
    if (-not (Test-Path $configPath)) { return $null }
    $parsed = (Get-Content $configPath -Raw) | ConvertFrom-Json
    return $parsed.apiBaseUrl
}

function Test-ApiAlive([string]$BaseUrl) {
    if (-not $BaseUrl) { return $false }

    try {
        $response = Invoke-WebRequest -Uri "$BaseUrl/get_products.php" -UseBasicParsing -TimeoutSec 8
        return ($response.StatusCode -eq 200)
    } catch {
        return $false
    }
}

Write-Host 'ReMarket demo environment starting...' -ForegroundColor Yellow

# ---------- Apache ----------
Write-Step 'Apache'
if (Test-PortOpen 80) {
    Write-Host 'Apache already running.' -ForegroundColor Green
} else {
    Write-Host 'Starting Apache...'
    Start-Process -FilePath $apacheExe -WindowStyle Hidden

    $started = $false
    for ($i = 0; $i -lt 20; $i++) {
        Start-Sleep -Milliseconds 700
        if (Test-PortOpen 80) { $started = $true; break }
    }

    if (-not $started) { throw 'Apache failed to start. Check the XAMPP log.' }
    Write-Host 'Apache started.' -ForegroundColor Green
}

# ---------- MySQL ----------
Write-Step 'MySQL'
if (Test-MySqlAlive) {
    Write-Host 'MySQL already running.' -ForegroundColor Green
} else {
    Write-Host 'Starting MySQL...'
    Start-Process -FilePath $mysqldExe -ArgumentList "--defaults-file=$myIni" -WindowStyle Hidden

    $started = $false
    for ($i = 0; $i -lt 30; $i++) {
        Start-Sleep -Milliseconds 800
        if (Test-MySqlAlive) { $started = $true; break }
    }

    if (-not $started) { throw 'MySQL failed to start. Check the XAMPP log.' }
    Write-Host 'MySQL started.' -ForegroundColor Green
}

# ---------- public tunnel ----------
Write-Step 'Public tunnel'
$tunnelUrl = $null

$existingBase = Get-ApiBaseFromConfig
if (Test-ApiAlive $existingBase) {
    $existingUri = [uri]$existingBase
    $tunnelUrl = $existingUri.GetLeftPart([System.UriPartial]::Authority)
    Write-Host 'Current tunnel still works; no new tunnel needed.' -ForegroundColor Green
    Write-Host $tunnelUrl -ForegroundColor Gray
}

if (-not $tunnelUrl) {
    Write-Host 'Creating a new Cloudflare quick tunnel...'

    $stamp  = Get-Date -Format 'yyyyMMdd-HHmmss'
    $logOut = Join-Path $env:TEMP "cloudflared-out-$stamp.log"
    $logErr = Join-Path $env:TEMP "cloudflared-err-$stamp.log"

    Start-Process -FilePath $cloudflared `
        -ArgumentList 'tunnel', '--url', 'http://localhost', '--no-autoupdate' `
        -RedirectStandardOutput $logOut `
        -RedirectStandardError $logErr `
        -WindowStyle Hidden

    $rateLimited = $false
    for ($i = 0; $i -lt 60; $i++) {
        Start-Sleep -Milliseconds 700

        $text = ''
        if (Test-Path $logErr) { $text = $text + (Get-Content $logErr -Raw -ErrorAction SilentlyContinue) }
        if (Test-Path $logOut) { $text = $text + (Get-Content $logOut -Raw -ErrorAction SilentlyContinue) }

        $found = [regex]::Match($text, 'https://[a-z0-9-]+\.trycloudflare\.com')
        if ($found.Success) {
            $tunnelUrl = $found.Value
            break
        }

        if ($text -match 'status 429') {
            $rateLimited = $true
            break
        }
    }

    if (-not $tunnelUrl) {
        Write-Host ''
        if ($rateLimited) {
            Write-Host 'Cloudflare is rate limiting this IP (429). Try again in 10-30 minutes.' -ForegroundColor Red
        } else {
            Write-Host 'Could not create a tunnel. Check the network connection.' -ForegroundColor Red
        }
        Write-Host "Manual command: $cloudflared tunnel --url http://localhost" -ForegroundColor Yellow
        exit 1
    }

    Write-Host "Tunnel: $tunnelUrl" -ForegroundColor Green
}

# ---------- update runtime config ----------
Write-Step 'Update runtime-config.json'
$apiBase = $tunnelUrl + '/remarket-backend'
$json = "{`n  `"apiBaseUrl`": `"$apiBase`"`n}`n"
[System.IO.File]::WriteAllText($configPath, $json, (New-Object System.Text.UTF8Encoding($false)))
Write-Host $apiBase -ForegroundColor Gray

# ---------- push ----------
Write-Step 'Push to GitHub'

# git 會把進度寫到 stderr，PowerShell 預設會當成錯誤而中止，所以這裡放寬
$previousPreference = $ErrorActionPreference
$ErrorActionPreference = 'Continue'

Push-Location $root

git add runtime-config.json 2>$null | Out-Null
git commit -m 'chore: update backend tunnel url (auto)' 2>$null | Out-Null
git push origin master 2>$null | Out-Null
$pushCode = $LASTEXITCODE

if ($pushCode -ne 0) {
    Write-Host 'Push rejected; rebasing on remote and retrying...' -ForegroundColor Yellow
    git pull --rebase origin master 2>$null | Out-Null
    git push origin master 2>$null | Out-Null
    $pushCode = $LASTEXITCODE
}

Pop-Location

$ErrorActionPreference = $previousPreference

if ($pushCode -eq 0) {
    Write-Host 'Pushed to GitHub (the site picks it up in about a minute).' -ForegroundColor Green
} else {
    Write-Host 'Push failed. Run manually: git push origin master' -ForegroundColor Red
}

# ---------- verify ----------
Write-Step 'Verify backend'
Start-Sleep -Seconds 3

$verified = $false
for ($i = 0; $i -lt 6; $i++) {
    if (Test-ApiAlive $apiBase) {
        $verified = $true
        break
    }
    Start-Sleep -Seconds 2
}

if ($verified) {
    Write-Host 'Backend OK (API 200).' -ForegroundColor Green
} else {
    Write-Host 'Backend not responding yet; the tunnel may need a bit more time.' -ForegroundColor Yellow
}

# ---------- done ----------
Write-Host ''
Write-Host '----------------------------------------' -ForegroundColor DarkGray
Write-Host " Tunnel: $tunnelUrl" -ForegroundColor White
Write-Host ' Site:   https://remarket-ckl.netlify.app' -ForegroundColor White
Write-Host '----------------------------------------' -ForegroundColor DarkGray
Write-Host ''
Write-Host 'You can close this window; Apache, MySQL and cloudflared keep running.' -ForegroundColor Gray
Write-Host 'To stop: press Stop in XAMPP and end cloudflared in Task Manager.' -ForegroundColor Gray
