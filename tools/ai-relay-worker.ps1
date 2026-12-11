<#
عامل المرحّل على جهاز المعالجة: يسحب طلبات النموذج المحلي من الموقع، ويرسلها إلى Ollama على هذا
الجهاز، ويعيد الجواب كما هو. الاتصال من الجهاز إلى الموقع فقط (HTTPS)، وOllama يبقى على 127.0.0.1.

  الإعداد: انسخ ai-relay.example.json إلى ai-relay.json بجانب هذا الملف، وضع فيه المفتاح.
  التشغيل:  powershell -ExecutionPolicy Bypass -File ai-relay-worker.ps1
  الإيقاف:  Ctrl+C (الطلب الجاري يعود للانتظار عند الموقع بعد مهلته ويُعاد)

يعمل على Windows PowerShell 5.1 وPowerShell 7، بلا PHP ولا Docker ولا نسخة من المشروع.
#>
param(
    [string]$Config = (Join-Path $PSScriptRoot 'ai-relay.json'),
    [int]$IdleSeconds = 2
)

$ErrorActionPreference = 'Stop'
if (-not (Test-Path $Config)) { throw "Config not found: $Config (copy ai-relay.example.json)" }
$cfg = Get-Content $Config -Raw -Encoding UTF8 | ConvertFrom-Json
$site = $cfg.url.TrimEnd('/')
$ollama = if ($cfg.ollama_url) { $cfg.ollama_url.TrimEnd('/') } else { 'http://127.0.0.1:11434' }
if (-not $cfg.token -or $cfg.token -like 'paste*') { throw 'Set "token" in ai-relay.json' }

Add-Type -AssemblyName System.Net.Http
[Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12
$utf8 = New-Object System.Text.UTF8Encoding($false)

$siteClient = New-Object System.Net.Http.HttpClient
$siteClient.Timeout = [TimeSpan]::FromSeconds(60)
$siteClient.DefaultRequestHeaders.Authorization = New-Object System.Net.Http.Headers.AuthenticationHeaderValue('Bearer', $cfg.token)
$siteClient.DefaultRequestHeaders.Accept.ParseAdd('application/json')
$ollamaClient = New-Object System.Net.Http.HttpClient
$ollamaClient.Timeout = [TimeSpan]::FromMinutes(15)

function Write-Log([string]$msg) { Write-Host ("[{0}] {1}" -f (Get-Date -Format 'yyyy-MM-dd HH:mm:ss'), $msg) }

# الموقع مزدحم أو انقطع الاتصال لحظة الإرسال: نعيد المحاولة، فضياع الجواب يوقف الطابور حتى تنتهي مهلة الطلب
function Send-Result([string]$id, [byte[]]$body, [hashtable]$headers) {
    $waits = @(3, 5, 10, 20, 30, 60, 60, 60)
    for ($attempt = 0; $attempt -le $waits.Count; $attempt++) {
        try {
            $content = New-Object System.Net.Http.ByteArrayContent(, $body)
            $content.Headers.ContentType = New-Object System.Net.Http.Headers.MediaTypeHeaderValue('application/json')
            $msg = New-Object System.Net.Http.HttpRequestMessage([System.Net.Http.HttpMethod]::Post, "$site/api/ai-relay/$id/result")
            $msg.Content = $content
            foreach ($k in $headers.Keys) { [void]$msg.Headers.TryAddWithoutValidation($k, [string]$headers[$k]) }
            $r = $siteClient.SendAsync($msg).GetAwaiter().GetResult()
            $code = [int]$r.StatusCode
            if ($r.IsSuccessStatusCode) { return }
            if ($code -eq 409) { Write-Log "  request $id expired on the site; result ignored"; return }
            if ($code -lt 500 -and $code -ne 429) { Write-Log "  sending result failed: HTTP $code"; return }
            $why = "HTTP $code"
        } catch {
            $why = $_.Exception.GetBaseException().Message
        }
        if ($attempt -eq $waits.Count) { break }
        Write-Log "  sending result failed ($why); retrying in $($waits[$attempt])s"
        Start-Sleep -Seconds $waits[$attempt]
    }
    Write-Log "  giving up on the result of request $id"
}

# Ollama متوقف: لا نسحب طلبات (وإلا فشلت واستهلكت محاولاتها). الموقع يعدّ الجهاز غير متصل فتنتظر المهام.
function Test-Ollama {
    try {
        $r = $ollamaClient.GetAsync("$ollama/v1/models").GetAwaiter().GetResult()
        return $r.IsSuccessStatusCode
    } catch { return $false }
}

Write-Log "Relay worker: $site  ->  $ollama"
$idleSince = $null
$ollamaDown = $false
while ($true) {
    try {
        if (-not (Test-Ollama)) {
            if (-not $ollamaDown) { Write-Log "Ollama is not running at $ollama; not taking requests until it starts"; $ollamaDown = $true }
            $idleSince = $null
            Start-Sleep -Seconds 15
            continue
        }
        if ($ollamaDown) { Write-Log 'Ollama is back'; $ollamaDown = $false }

        $empty = New-Object System.Net.Http.ByteArrayContent(, [byte[]]@())
        $claim = $siteClient.PostAsync("$site/api/ai-relay/claim", $empty).GetAwaiter().GetResult()
        $code = [int]$claim.StatusCode
        if ($code -eq 204) {
            if (-not $idleSince) { $idleSince = Get-Date; Write-Log 'Waiting for requests...' }
            Start-Sleep -Seconds $IdleSeconds
            continue
        }
        if ($code -eq 401) { throw 'Token rejected by the site (check "token")' }
        if ($code -eq 404) { throw 'Relay is disabled on the site (LOCAL_AI_RELAY_TOKEN not set)' }
        if (-not $claim.IsSuccessStatusCode) { Write-Log "Claim failed: HTTP $code"; Start-Sleep -Seconds 30; continue }
        $idleSince = $null

        $id = ($claim.Headers.GetValues('X-Relay-Id') | Select-Object -First 1)
        $payload = $claim.Content.ReadAsByteArrayAsync().GetAwaiter().GetResult()
        $started = Get-Date
        Write-Log "Request $id ($([math]::Round($payload.Length / 1024)) KB)"

        try {
            $req = New-Object System.Net.Http.ByteArrayContent(, $payload)
            $req.Headers.ContentType = New-Object System.Net.Http.Headers.MediaTypeHeaderValue('application/json')
            $reply = $ollamaClient.PostAsync("$ollama/v1/chat/completions", $req).GetAwaiter().GetResult()
            $body = $reply.Content.ReadAsByteArrayAsync().GetAwaiter().GetResult()
            $status = [int]$reply.StatusCode
        } catch {
            $err = $_.Exception.GetBaseException().Message
            Write-Log "  Ollama unreachable: $err"
            Send-Result $id ([byte[]]@()) @{ 'X-Relay-Error' = [Uri]::EscapeDataString("Ollama: $err") }
            Start-Sleep -Seconds 10
            continue
        }

        $secs = ((Get-Date) - $started).TotalSeconds
        $out = 0
        try { $out = [int](($utf8.GetString($body) | ConvertFrom-Json).usage.completion_tokens) } catch { }
        $speed = if ($secs -gt 0) { [math]::Round($out / $secs, 1) } else { 0 }
        Write-Log ("  HTTP {0} in {1:N1}s, {2} tokens ({3} tok/s)" -f $status, $secs, $out, $speed)
        Send-Result $id $body @{ 'X-Ollama-Status' = $status }
    } catch {
        $msg = $_.Exception.GetBaseException().Message
        if ($msg -like 'Token rejected*' -or $msg -like 'Relay is disabled*') { Write-Log $msg; exit 1 }
        Write-Log "Site unreachable: $msg (retrying in 30s)"
        Start-Sleep -Seconds 30
    }
}
