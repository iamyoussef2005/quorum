$baseUrl = "http://127.0.0.1:8000"
Write-Host "==========================================================" -ForegroundColor Cyan
Write-Host "   APEXLEDGER - ENTERPRISE END-TO-END API TEST SUITE      " -ForegroundColor Cyan
Write-Host "==========================================================" -ForegroundColor Cyan

function Assert-Result($stepName, $condition, $details = "") {
    if ($condition) {
        Write-Host " [PASS] $stepName" -ForegroundColor Green
        if ($details) { Write-Host "        -> $details" -ForegroundColor DarkGray }
    } else {
        Write-Host " [FAIL] $stepName" -ForegroundColor Red
        if ($details) { Write-Host "        -> $details" -ForegroundColor Yellow }
        exit 1
    }
}

# 1. Onboard a New Tenant
Write-Host "`n>>> 1. Testing Tenant Onboarding (POST /api/v1/tenants)" -ForegroundColor Yellow
$tenantBody = @{
    name = "Apex Enterprise Institutional Corp"
    webhook_url = "https://webhook.site/enterprise-test"
} | ConvertTo-Json

$tenantRes = Invoke-RestMethod -Uri "$baseUrl/api/v1/tenants" -Method Post -Body $tenantBody -ContentType "application/json"
$apiKey = $tenantRes.api_key
$tenantId = $tenantRes.tenant.id

Assert-Result "Tenant registration" ($tenantRes.tenant.name -eq "Apex Enterprise Institutional Corp") "Tenant ID: $tenantId"
Assert-Result "API Key generated" ($apiKey -like "ak_*") "Key: $apiKey"

$authHeaders = @{
    "X-Api-Key" = $apiKey
    "Content-Type" = "application/json"
}

# 2. Create Master Clearing Account
Write-Host "`n>>> 2. Testing Account Creation (POST /api/v1/accounts)" -ForegroundColor Yellow
$clearingBody = @{
    name = "USD Liquidity Clearing Pool"
    currency = "USD"
    type = "asset"
    allow_overdraft = $true
    overdraft_limit = 1000000000
} | ConvertTo-Json
$clearingRes = Invoke-RestMethod -Uri "$baseUrl/api/v1/accounts" -Method Post -Headers $authHeaders -Body $clearingBody
$clearingId = $clearingRes.id

$escrowBody = @{
    name = "USD Escrow Pre-Auth Vault"
    currency = "USD"
    type = "asset"
} | ConvertTo-Json
$escrowRes = Invoke-RestMethod -Uri "$baseUrl/api/v1/accounts" -Method Post -Headers $authHeaders -Body $escrowBody
$escrowId = $escrowRes.id

$aliceBody = @{
    name = "Customer Alice USD"
    currency = "USD"
    type = "asset"
} | ConvertTo-Json
$aliceRes = Invoke-RestMethod -Uri "$baseUrl/api/v1/accounts" -Method Post -Headers $authHeaders -Body $aliceBody
$aliceId = $aliceRes.id

$bobBody = @{
    name = "Merchant Bob USD"
    currency = "USD"
    type = "asset"
} | ConvertTo-Json
$bobRes = Invoke-RestMethod -Uri "$baseUrl/api/v1/accounts" -Method Post -Headers $authHeaders -Body $bobBody
$bobId = $bobRes.id

Assert-Result "Institutional Accounts Created" ($clearingId -and $escrowId -and $aliceId -and $bobId)

# 3. Deposit $20,000 into Alice's account (2,000,000 cents)
Write-Host "`n>>> 3. Testing Deposit Funds (POST /api/v1/deposits)" -ForegroundColor Yellow
$depositKey = "dep-" + [guid]::NewGuid().ToString()
$depositHeaders = @{
    "X-Api-Key" = $apiKey
    "X-Idempotency-Key" = $depositKey
    "Content-Type" = "application/json"
}
$depositBody = @{
    account_id = $aliceId
    clearing_account_id = $clearingId
    amount = 2000000
    description = "Wire deposit into Alice Wallet"
} | ConvertTo-Json

$depositRes = Invoke-RestMethod -Uri "$baseUrl/api/v1/deposits" -Method Post -Headers $depositHeaders -Body $depositBody
Assert-Result "Deposit executed" ($depositRes.message -eq "Deposit executed successfully.") "Ref: $($depositRes.journal.reference_id)"

# 4. Two-Phase Commit: Create Pre-Authorization Hold ($500.00 / 50,000 cents)
Write-Host "`n>>> 4. Testing Two-Phase Pre-Auth Hold (POST /api/v1/holds)" -ForegroundColor Yellow
$holdKey = "hold-" + [guid]::NewGuid().ToString()
$holdHeaders = @{
    "X-Api-Key" = $apiKey
    "X-Idempotency-Key" = $holdKey
    "Content-Type" = "application/json"
}
$holdBody = @{
    source_account_id = $aliceId
    escrow_account_id = $escrowId
    amount = 50000
    expires_in_days = 7
    description = "Hotel Booking Pre-Authorization"
} | ConvertTo-Json

$holdRes = Invoke-RestMethod -Uri "$baseUrl/api/v1/holds" -Method Post -Headers $holdHeaders -Body $holdBody
$holdId = $holdRes.hold.id
Assert-Result "Hold created and funds frozen" ($holdRes.hold.status -eq "active" -and $holdRes.hold.amount -eq 50000) "Hold ID: $holdId"

# Verify Alice balance reduced by held amount (20,000 - 500 = $19,500)
$aliceCheck = Invoke-RestMethod -Uri "$baseUrl/api/v1/accounts/$aliceId" -Method Get -Headers $authHeaders
Assert-Result "Alice balance correctly reflects hold deduction" ($aliceCheck.account.cached_balance -eq 1950000) "Available: `$19,500.00"

# 5. Capture Hold (Merchant captures $400, $100 refunded to Alice)
Write-Host "`n>>> 5. Testing Capture Hold with Partial Remainder Refund (POST /api/v1/holds/{id}/capture)" -ForegroundColor Yellow
$captureBody = @{
    destination_account_id = $bobId
    amount = 40000 # Partial capture of $400 out of $500 held!
} | ConvertTo-Json

$captureRes = Invoke-RestMethod -Uri "$baseUrl/api/v1/holds/$holdId/capture" -Method Post -Headers $authHeaders -Body $captureBody
Assert-Result "Hold captured and settled" ($captureRes.hold.status -eq "captured") "Status: $($captureRes.hold.status)"

# Verify Bob received $400 and Alice received $100 refund
$bobCheck = Invoke-RestMethod -Uri "$baseUrl/api/v1/accounts/$bobId" -Method Get -Headers $authHeaders
$aliceAfterCapture = Invoke-RestMethod -Uri "$baseUrl/api/v1/accounts/$aliceId" -Method Get -Headers $authHeaders
Assert-Result "Merchant Bob credited with captured amount" ($bobCheck.account.cached_balance -eq 40000) "Bob balance: `$400.00"
Assert-Result "Alice credited with uncaptured $100 remainder" ($aliceAfterCapture.account.cached_balance -eq 1960000) "Alice balance: `$19,600.00"

# 6. Test Multi-Currency FX Rates (GET /api/v1/exchange-rates)
Write-Host "`n>>> 6. Testing Multi-Currency FX Rates (GET & POST /api/v1/exchange-rates)" -ForegroundColor Yellow
$rateBody = @{
    base_currency = "USD"
    target_currency = "GBP"
    rate = 0.790000
    fee_percentage = 0.50
} | ConvertTo-Json
$rateRes = Invoke-RestMethod -Uri "$baseUrl/api/v1/exchange-rates" -Method Post -Headers $authHeaders -Body $rateBody
Assert-Result "New FX Rate Pair Created" ($rateRes.base_currency -eq "USD" -and $rateRes.target_currency -eq "GBP") "Rate: 1 USD = $($rateRes.rate) GBP"

$ratesList = Invoke-RestMethod -Uri "$baseUrl/api/v1/exchange-rates" -Method Get -Headers $authHeaders
Assert-Result "FX Rates Catalog" ($ratesList.Count -ge 4) "Active Currency Pairs: $($ratesList.Count)"

# 7. Test Observability & System Metrics (GET /api/v1/metrics)
Write-Host "`n>>> 7. Testing System Observability & Prometheus Metrics (GET /api/v1/metrics)" -ForegroundColor Yellow
$metricsRes = Invoke-RestMethod -Uri "$baseUrl/api/v1/metrics" -Method Get
Assert-Result "Metrics operational" ($metricsRes.system.status -eq "operational") "Version: $($metricsRes.system.version)"
Assert-Result "Double-entry integrity verified via metrics" ($metricsRes.observability.double_entry_audit_healthy -eq $true) "Double-Entry Invariant: Healthy"

# 8. Test OpenAPI Documentation Availability (GET /docs/api)
Write-Host "`n>>> 8. Testing Interactive OpenAPI Documentation (GET /docs/api)" -ForegroundColor Yellow
$docRes = Invoke-WebRequest -Uri "$baseUrl/docs/api" -Method Get -UseBasicParsing
Assert-Result "Swagger / Scramble OpenAPI 3.0 Documentation Live" ($docRes.StatusCode -eq 200) "HTTP Status: $($docRes.StatusCode)"

# 9. Test Real-Time Fraud & Anomaly Shield
Write-Host "`n>>> 9. Testing Real-Time Fraud Shield (High-Value Breach)" -ForegroundColor Yellow
try {
    $hugeTransfer = @{
        source_account_id = $aliceId
        destination_account_id = $bobId
        amount = 60000000 # $600,000 (exceeds $500k threshold)
        currency = "USD"
    } | ConvertTo-Json

    Invoke-RestMethod -Uri "$baseUrl/api/v1/transfers" -Method Post -Headers $authHeaders -Body $hugeTransfer -ErrorAction Stop
    Assert-Result "Fraud shield should have blocked transaction" $false
} catch {
    $code = $_.Exception.Response.StatusCode.value__
    Assert-Result "Fraud Shield blocked high-value anomaly with 403 Forbidden" ($code -eq 403) "HTTP 403 Security Alert Received"
}

Write-Host "`n==========================================================" -ForegroundColor Green
Write-Host "   ALL ENTERPRISE SUITE TESTS PASSED WITH 100% SUCCESS!   " -ForegroundColor Green
Write-Host "==========================================================" -ForegroundColor Green
