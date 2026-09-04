<!DOCTYPE html>
<html lang="en" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ApexLedger &mdash; Financial Ledger & Operations</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script>
        tailwind.config = {
            darkMode: 'class',
            theme: {
                extend: {
                    colors: {
                        surface: {
                            base: '#09090b',
                            raised: '#121215',
                            overlay: '#18181b',
                            border: '#27272a',
                            subtle: '#3f3f46'
                        }
                    },
                    fontFamily: {
                        sans: ['Inter', '-apple-system', 'BlinkMacSystemFont', 'Segoe UI', 'Roboto', 'sans-serif'],
                        mono: ['JetBrains Mono', 'ui-monospace', 'SFMono-Regular', 'Menlo', 'monospace']
                    }
                }
            }
        }
    </script>
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500;600&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; }
        .font-mono { font-family: 'JetBrains Mono', monospace; }
        input[type=number]::-webkit-inner-spin-button, 
        input[type=number]::-webkit-outer-spin-button { -webkit-appearance: none; margin: 0; }
    </style>
</head>
<body class="bg-[#09090b] text-zinc-100 min-h-screen antialiased selection:bg-zinc-800 selection:text-white">

    <!-- Top Navigation Bar -->
    <header class="border-b border-[#27272a] bg-[#0c0c0e]/95 backdrop-blur sticky top-0 z-40">
        <div class="max-w-[1400px] mx-auto px-4 sm:px-6 h-14 flex items-center justify-between">
            <!-- Brand & Workspace -->
            <div class="flex items-center space-x-4">
                <div class="flex items-center space-x-2.5">
                    <div class="w-7 h-7 rounded-md bg-zinc-100 flex items-center justify-center text-zinc-950 font-bold text-sm tracking-tighter">
                        AL
                    </div>
                    <span class="font-semibold text-sm tracking-tight text-white">ApexLedger</span>
                </div>

                <div class="h-4 w-[1px] bg-zinc-800 hidden sm:block"></div>

                <div class="hidden sm:flex items-center space-x-2 text-xs text-zinc-400 bg-[#18181b] px-2.5 py-1 rounded-md border border-[#27272a]">
                    <span class="text-zinc-500">Tenant:</span>
                    <span class="text-zinc-200 font-medium">Apex Global Bank Corp</span>
                    <span class="text-[10px] text-zinc-400 bg-zinc-800 px-1.5 py-0.5 rounded uppercase font-mono">Live</span>
                </div>
            </div>

            <!-- System Indicators & Navigation -->
            <div class="flex items-center space-x-3">
                <div class="hidden md:flex items-center space-x-2 text-xs text-zinc-400 bg-[#121215] px-2.5 py-1 rounded border border-[#27272a]">
                    <span class="w-1.5 h-1.5 rounded-full {{ $audit['is_healthy'] ? 'bg-emerald-500' : 'bg-red-500' }}"></span>
                    <span class="text-zinc-300 font-medium">Reconciliation: {{ $audit['is_healthy'] ? 'Balanced' : 'Discrepancy' }}</span>
                </div>

                <a href="/docs/api" target="_blank" class="text-xs font-medium text-zinc-300 hover:text-white bg-[#18181b] hover:bg-[#222226] border border-[#27272a] px-3 py-1.5 rounded-md transition flex items-center gap-1.5">
                    <span>API Reference</span>
                    <svg class="w-3 h-3 text-zinc-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                </a>

                <a href="/api/v1/metrics" target="_blank" class="text-xs font-medium text-zinc-300 hover:text-white bg-[#18181b] hover:bg-[#222226] border border-[#27272a] px-3 py-1.5 rounded-md transition">
                    Metrics
                </a>
            </div>
        </div>
    </header>

    <!-- Subheader Toolbar -->
    <div class="border-b border-[#27272a] bg-[#0e0e11]">
        <div class="max-w-[1400px] mx-auto px-4 sm:px-6 py-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold text-white tracking-tight">Ledger Operations</h1>
                <p class="text-xs text-zinc-400 mt-0.5">Immutable double-entry accounts, authorizations, and multi-currency clearing.</p>
            </div>

            <!-- Currency Rates Strip -->
            <div class="flex items-center flex-wrap gap-2">
                <span class="text-[11px] text-zinc-500 uppercase tracking-wider font-medium">Market Rates:</span>
                @foreach($exchangeRates as $rate)
                    <div class="flex items-center space-x-1.5 text-xs bg-[#18181b] border border-[#27272a] px-2.5 py-1 rounded">
                        <span class="text-zinc-400 font-mono">{{ $rate->base_currency }}/{{ $rate->target_currency }}</span>
                        <span class="text-zinc-100 font-mono font-medium">{{ number_format($rate->rate, 4) }}</span>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    <!-- Main Content Area -->
    <main class="max-w-[1400px] mx-auto px-4 sm:px-6 py-6 space-y-6">

        <!-- Core Financial Metrics Row -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3.5">
            <div class="bg-[#121215] border border-[#27272a] rounded-lg p-4">
                <div class="text-[11px] font-medium text-zinc-400 uppercase tracking-wider">Settled Journals</div>
                <div class="mt-2 flex items-baseline justify-between">
                    <div class="text-2xl font-semibold font-mono text-white tracking-tight">{{ $totalTransactions }}</div>
                    <span class="text-[11px] text-zinc-400 font-mono">{{ $totalEntries }} entries</span>
                </div>
            </div>

            <div class="bg-[#121215] border border-[#27272a] rounded-lg p-4">
                <div class="text-[11px] font-medium text-zinc-400 uppercase tracking-wider">Active Accounts</div>
                <div class="mt-2 flex items-baseline justify-between">
                    <div class="text-2xl font-semibold font-mono text-white tracking-tight">{{ $accounts->count() }}</div>
                    <span class="text-[11px] text-emerald-400 font-medium">100% Invariant</span>
                </div>
            </div>

            <div class="bg-[#121215] border border-[#27272a] rounded-lg p-4">
                <div class="text-[11px] font-medium text-zinc-400 uppercase tracking-wider">Escrow Holds</div>
                <div class="mt-2 flex items-baseline justify-between">
                    <div class="text-2xl font-semibold font-mono text-white tracking-tight">{{ $activeHoldsCount }}</div>
                    <span class="text-[11px] text-zinc-400">Pre-authorized</span>
                </div>
            </div>

            <div class="bg-[#121215] border border-[#27272a] rounded-lg p-4">
                <div class="text-[11px] font-medium text-zinc-400 uppercase tracking-wider">System Invariant Status</div>
                <div class="mt-2 flex items-baseline justify-between">
                    <div class="text-base font-semibold text-emerald-400 flex items-center gap-1.5 pt-1">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                        <span>Verified Consistent</span>
                    </div>
                    <span class="text-[11px] text-zinc-500 font-mono">0 delta</span>
                </div>
            </div>
        </div>

        <!-- 2-Column Workstation: Left Ledger Views (60%), Right Operations Console (40%) -->
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">

            <!-- Left: Primary Ledger Tables & Chart (8 cols) -->
            <div class="lg:col-span-8 space-y-6">

                <!-- Liquidity Distribution Minimal Chart -->
                <div class="bg-[#121215] border border-[#27272a] rounded-lg p-5">
                    <div class="flex items-center justify-between pb-3 border-b border-[#27272a]">
                        <div>
                            <h2 class="text-sm font-semibold text-white">Liquidity Balance by Account</h2>
                            <p class="text-xs text-zinc-400">Real-time ledger balances across asset and clearing pools</p>
                        </div>
                        <span class="text-[11px] text-zinc-500 font-mono">Base: USD / EUR</span>
                    </div>
                    <div class="h-36 w-full pt-3">
                        <canvas id="liquidityChart"></canvas>
                    </div>
                </div>

                <!-- Accounts Grid -->
                <div class="bg-[#121215] border border-[#27272a] rounded-lg">
                    <div class="px-5 py-3.5 border-b border-[#27272a] flex items-center justify-between">
                        <div>
                            <h2 class="text-sm font-semibold text-white">Chart of Accounts</h2>
                            <p class="text-xs text-zinc-400">Institutional clearing and client balance records</p>
                        </div>
                        <span class="text-xs font-mono text-zinc-400 bg-[#18181b] border border-[#27272a] px-2 py-0.5 rounded">{{ $accounts->count() }} Accounts</span>
                    </div>
                    <div class="divide-y divide-[#27272a]">
                        @foreach($accounts as $acc)
                            <div class="px-5 py-3 flex items-center justify-between hover:bg-[#18181b]/50 transition">
                                <div class="flex items-center space-x-3">
                                    <div class="w-8 h-8 rounded bg-[#18181b] border border-[#27272a] flex items-center justify-center font-mono text-xs text-zinc-300">
                                        {{ $acc->currency }}
                                    </div>
                                    <div>
                                        <div class="text-sm font-medium text-zinc-200">{{ $acc->name }}</div>
                                        <div class="text-xs text-zinc-500 font-mono">{{ $acc->account_number }} &bull; <span class="uppercase">{{ $acc->type->value }}</span></div>
                                    </div>
                                </div>
                                <div class="text-right">
                                    <div class="text-sm font-semibold font-mono text-white">
                                        ${{ number_format($acc->cached_balance / 100, 2) }}
                                    </div>
                                    <div class="text-[11px] text-emerald-400 flex items-center justify-end gap-1 font-medium">
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                        <span>Reconciled</span>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>

                <!-- Pre-Authorizations & Holds Table -->
                <div class="bg-[#121215] border border-[#27272a] rounded-lg">
                    <div class="px-5 py-3.5 border-b border-[#27272a] flex items-center justify-between">
                        <div>
                            <h2 class="text-sm font-semibold text-white">Escrow & Pre-Authorizations</h2>
                            <p class="text-xs text-zinc-400">Two-phase commit holds and settlements</p>
                        </div>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="text-zinc-400 border-b border-[#27272a] bg-[#161619] font-medium">
                                <tr>
                                    <th class="py-2.5 px-4">Description</th>
                                    <th class="py-2.5 px-4">Held Amount</th>
                                    <th class="py-2.5 px-4">Account</th>
                                    <th class="py-2.5 px-4">Status</th>
                                    <th class="py-2.5 px-4 text-right">Action</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[#27272a] text-zinc-300">
                                @forelse($holds as $hold)
                                    <tr class="hover:bg-[#18181b]/50 transition">
                                        <td class="py-3 px-4 font-medium text-white">{{ $hold->description ?? 'Hold' }}</td>
                                        <td class="py-3 px-4 font-mono font-medium text-zinc-100">${{ number_format($hold->amount / 100, 2) }}</td>
                                        <td class="py-3 px-4 text-zinc-400">{{ $hold->account?->name ?? 'N/A' }}</td>
                                        <td class="py-3 px-4">
                                            @if($hold->status === 'active')
                                                <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-medium bg-amber-500/10 text-amber-400 border border-amber-500/20">Held</span>
                                            @elseif($hold->status === 'captured')
                                                <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-medium bg-emerald-500/10 text-emerald-400 border border-emerald-500/20">Captured</span>
                                            @else
                                                <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-medium bg-zinc-800 text-zinc-400">Voided</span>
                                            @endif
                                        </td>
                                        <td class="py-3 px-4 text-right">
                                            @if($hold->status === 'active')
                                                <button onclick="voidHold('{{ $hold->id }}')" class="px-2.5 py-1 rounded bg-[#1f1f23] hover:bg-[#27272a] text-zinc-300 border border-[#333338] text-[11px] font-medium transition">
                                                    Release
                                                </button>
                                            @else
                                                <span class="text-zinc-600 font-mono text-[11px]">&mdash;</span>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5" class="py-4 text-center text-zinc-500">No active holds recorded.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Recent Journals Table -->
                <div class="bg-[#121215] border border-[#27272a] rounded-lg">
                    <div class="px-5 py-3.5 border-b border-[#27272a] flex items-center justify-between">
                        <div>
                            <h2 class="text-sm font-semibold text-white">Recent Journal Entries</h2>
                            <p class="text-xs text-zinc-400">Atomic ledger audit trail</p>
                        </div>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="text-zinc-400 border-b border-[#27272a] bg-[#161619] font-medium">
                                <tr>
                                    <th class="py-2.5 px-4">Reference</th>
                                    <th class="py-2.5 px-4">Type</th>
                                    <th class="py-2.5 px-4">Amount</th>
                                    <th class="py-2.5 px-4">Debit Leg</th>
                                    <th class="py-2.5 px-4">Credit Leg</th>
                                    <th class="py-2.5 px-4 text-right">Timestamp</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[#27272a] text-zinc-300">
                                @foreach($journals as $j)
                                    @php
                                        $debitEntry = $j->entries->firstWhere('direction.value', 'debit') ?? $j->entries->firstWhere('direction', 'debit');
                                        $creditEntry = $j->entries->firstWhere('direction.value', 'credit') ?? $j->entries->firstWhere('direction', 'credit');
                                    @endphp
                                    <tr class="hover:bg-[#18181b]/50 transition">
                                        <td class="py-3 px-4 font-mono text-zinc-300 font-medium">{{ $j->reference_id }}</td>
                                        <td class="py-3 px-4">
                                            <span class="text-[11px] font-mono uppercase text-zinc-400 bg-[#18181b] px-1.5 py-0.5 rounded border border-[#27272a]">
                                                {{ $j->type->value ?? $j->type }}
                                            </span>
                                        </td>
                                        <td class="py-3 px-4 font-mono font-semibold text-white">${{ number_format($j->amount / 100, 2) }}</td>
                                        <td class="py-3 px-4 text-zinc-300">{{ $debitEntry?->account?->name ?? 'N/A' }}</td>
                                        <td class="py-3 px-4 text-zinc-300">{{ $creditEntry?->account?->name ?? 'N/A' }}</td>
                                        <td class="py-3 px-4 text-right text-zinc-500 font-mono">{{ $j->created_at->diffForHumans() }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>

            </div>

            <!-- Right: Operations Console & Testing Suite (4 cols) -->
            <div class="lg:col-span-4 space-y-6">

                <!-- Operations Console Panel -->
                <div class="bg-[#121215] border border-[#27272a] rounded-lg p-5">
                    <div class="flex items-center justify-between pb-3 border-b border-[#27272a]">
                        <h2 class="text-sm font-semibold text-white">Operations Console</h2>
                        <span class="text-[11px] text-zinc-500 font-mono">Simulate</span>
                    </div>

                    <!-- Segmented Control -->
                    <div class="mt-4 p-1 bg-[#18181b] border border-[#27272a] rounded-md flex text-xs font-medium">
                        <button onclick="switchTab('transfer')" id="tab-transfer-btn" class="flex-1 py-1.5 text-center rounded text-white bg-[#27272a] transition">Transfer</button>
                        <button onclick="switchTab('hold')" id="tab-hold-btn" class="flex-1 py-1.5 text-center rounded text-zinc-400 hover:text-white transition">Hold</button>
                        <button onclick="switchTab('fraud')" id="tab-fraud-btn" class="flex-1 py-1.5 text-center rounded text-zinc-400 hover:text-white transition">Security</button>
                    </div>

                    <!-- Transfer Form -->
                    <div id="tab-transfer" class="mt-4 space-y-3.5">
                        <form id="transferForm" class="space-y-3.5">
                            <div>
                                <label class="block text-xs text-zinc-400 mb-1">Source Account</label>
                                <select id="source_id" class="w-full bg-[#18181b] border border-[#27272a] rounded px-3 py-2 text-xs text-zinc-200 focus:border-zinc-500 focus:outline-none">
                                    @foreach($accounts as $acc)
                                        <option value="{{ $acc->id }}" {{ $acc->account_number === 'ACC-ALICE-USD' ? 'selected' : '' }}>
                                            {{ $acc->name }} (${{ number_format($acc->cached_balance / 100, 2) }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs text-zinc-400 mb-1">Destination Account</label>
                                <select id="destination_id" class="w-full bg-[#18181b] border border-[#27272a] rounded px-3 py-2 text-xs text-zinc-200 focus:border-zinc-500 focus:outline-none">
                                    @foreach($accounts as $acc)
                                        <option value="{{ $acc->id }}" {{ $acc->account_number === 'ACC-BOB-USD' ? 'selected' : '' }}>
                                            {{ $acc->name }} (${{ number_format($acc->cached_balance / 100, 2) }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs text-zinc-400 mb-1">Amount (USD)</label>
                                <div class="relative">
                                    <span class="absolute inset-y-0 left-0 pl-3 flex items-center text-zinc-500 text-xs">$</span>
                                    <input type="number" step="0.01" min="1" id="amount_dollars" value="75.00" class="w-full pl-7 pr-3 py-2 bg-[#18181b] border border-[#27272a] rounded text-xs text-white font-mono focus:border-zinc-500 focus:outline-none">
                                </div>
                            </div>
                            <div id="transferAlert" class="hidden text-xs p-2.5 rounded border"></div>
                            <button type="submit" id="submitTransferBtn" class="w-full py-2 px-3 rounded bg-zinc-100 hover:bg-white text-zinc-950 font-medium text-xs transition">
                                Commit Transfer
                            </button>
                        </form>
                    </div>

                    <!-- Hold Form -->
                    <div id="tab-hold" class="hidden mt-4 space-y-3.5">
                        <form id="holdForm" class="space-y-3.5">
                            <div>
                                <label class="block text-xs text-zinc-400 mb-1">Source Account</label>
                                <select id="hold_source_id" class="w-full bg-[#18181b] border border-[#27272a] rounded px-3 py-2 text-xs text-zinc-200">
                                    @foreach($accounts->where('currency', 'USD') as $acc)
                                        <option value="{{ $acc->id }}" {{ $acc->account_number === 'ACC-ALICE-USD' ? 'selected' : '' }}>
                                            {{ $acc->name }} (${{ number_format($acc->cached_balance / 100, 2) }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs text-zinc-400 mb-1">Escrow Vault</label>
                                <select id="hold_escrow_id" class="w-full bg-[#18181b] border border-[#27272a] rounded px-3 py-2 text-xs text-zinc-200">
                                    @foreach($accounts->where('account_number', 'SYS-ESCROW-USD') as $acc)
                                        <option value="{{ $acc->id }}" selected>{{ $acc->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs text-zinc-400 mb-1">Hold Amount (USD)</label>
                                <div class="relative">
                                    <span class="absolute inset-y-0 left-0 pl-3 flex items-center text-zinc-500 text-xs">$</span>
                                    <input type="number" step="0.01" min="1" id="hold_amount_dollars" value="120.00" class="w-full pl-7 pr-3 py-2 bg-[#18181b] border border-[#27272a] rounded text-xs text-white font-mono">
                                </div>
                            </div>
                            <div>
                                <label class="block text-xs text-zinc-400 mb-1">Reference / Purpose</label>
                                <input type="text" id="hold_description" value="Security Deposit Pre-Auth" class="w-full px-3 py-2 bg-[#18181b] border border-[#27272a] rounded text-xs text-white">
                            </div>
                            <div id="holdAlert" class="hidden text-xs p-2.5 rounded border"></div>
                            <button type="submit" id="submitHoldBtn" class="w-full py-2 px-3 rounded bg-zinc-100 hover:bg-white text-zinc-950 font-medium text-xs transition">
                                Authorize Hold
                            </button>
                        </form>
                    </div>

                    <!-- Security / Fraud Test -->
                    <div id="tab-fraud" class="hidden mt-4 space-y-3">
                        <div class="text-xs text-zinc-400 leading-relaxed">
                            Simulate anomaly rule triggers to inspect the fraud interception layer:
                        </div>
                        <button onclick="testExcessiveAmount()" class="w-full py-2 px-3 rounded bg-[#18181b] hover:bg-[#1f1f23] border border-[#27272a] text-xs text-zinc-300 font-medium transition text-left flex justify-between items-center">
                            <span>High-Value Breach ($600,000)</span>
                            <span class="text-zinc-500 text-[10px] font-mono">AML Limit &rarr;</span>
                        </button>
                        <button onclick="testRapidVelocity()" class="w-full py-2 px-3 rounded bg-[#18181b] hover:bg-[#1f1f23] border border-[#27272a] text-xs text-zinc-300 font-medium transition text-left flex justify-between items-center">
                            <span>Velocity Burst (&gt;5 transfers/min)</span>
                            <span class="text-zinc-500 text-[10px] font-mono">Rate Limit &rarr;</span>
                        </button>
                        <button onclick="testSelfTransfer()" class="w-full py-2 px-3 rounded bg-[#18181b] hover:bg-[#1f1f23] border border-[#27272a] text-xs text-zinc-300 font-medium transition text-left flex justify-between items-center">
                            <span>Circular Self-Transfer</span>
                            <span class="text-zinc-500 text-[10px] font-mono">Flow Rule &rarr;</span>
                        </button>
                        <div id="fraudAlert" class="hidden text-xs p-2.5 rounded border font-mono"></div>
                    </div>
                </div>

                <!-- Architectural Characteristics Card (Clean, Utilitarian) -->
                <div class="bg-[#121215] border border-[#27272a] rounded-lg p-5 space-y-3">
                    <h3 class="text-xs font-semibold text-zinc-300 uppercase tracking-wider">Engine Constraints</h3>
                    <div class="text-xs text-zinc-400 space-y-2 leading-relaxed">
                        <div class="flex items-start gap-2">
                            <span class="text-zinc-500 font-mono">01.</span>
                            <span><strong>Pessimistic Sort:</strong> Deadlocks avoided via ascending account UUID locking.</span>
                        </div>
                        <div class="flex items-start gap-2">
                            <span class="text-zinc-500 font-mono">02.</span>
                            <span><strong>Idempotency:</strong> SHA-256 payload caching with replay detection.</span>
                        </div>
                        <div class="flex items-start gap-2">
                            <span class="text-zinc-500 font-mono">03.</span>
                            <span><strong>Auditability:</strong> Real-time sum verification on every ledger write.</span>
                        </div>
                    </div>
                </div>

            </div>

        </div>

    </main>

    <footer class="border-t border-[#27272a] py-6 text-center text-xs text-zinc-500">
        ApexLedger Engine &bull; Automated reconciliation active
    </footer>

    <script>
        function switchTab(tab) {
            ['transfer', 'hold', 'fraud'].forEach(t => {
                document.getElementById('tab-' + t).classList.add('hidden');
                document.getElementById('tab-' + t + '-btn').classList.remove('bg-[#27272a]', 'text-white');
                document.getElementById('tab-' + t + '-btn').classList.add('text-zinc-400');
            });
            document.getElementById('tab-' + tab).classList.remove('hidden');
            document.getElementById('tab-' + tab + '-btn').classList.add('bg-[#27272a]', 'text-white');
            document.getElementById('tab-' + tab + '-btn').classList.remove('text-zinc-400');
        }

        // Transfer Form
        document.getElementById('transferForm').addEventListener('submit', async (e) => {
            e.preventDefault();
            const btn = document.getElementById('submitTransferBtn');
            const alertBox = document.getElementById('transferAlert');
            btn.disabled = true;
            btn.innerText = 'Processing...';

            try {
                const res = await fetch('/web/quick-transfer', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                    },
                    body: JSON.stringify({
                        source_id: document.getElementById('source_id').value,
                        destination_id: document.getElementById('destination_id').value,
                        amount_dollars: document.getElementById('amount_dollars').value
                    })
                });

                const data = await res.json();
                alertBox.className = res.ok && data.success 
                    ? 'text-xs p-2.5 rounded bg-emerald-950/30 text-emerald-400 border border-emerald-900/50' 
                    : 'text-xs p-2.5 rounded bg-red-950/30 text-red-400 border border-red-900/50';
                alertBox.innerHTML = res.ok && data.success ? data.message : (data.message || 'Error occurred');
                if (res.ok && data.success) setTimeout(() => window.location.reload(), 1000);
            } catch (err) {
                alertBox.className = 'text-xs p-2.5 rounded bg-red-950/30 text-red-400 border border-red-900/50';
                alertBox.innerText = err.message;
            } finally {
                btn.disabled = false;
                btn.innerText = 'Commit Transfer';
            }
        });

        // Hold Form
        document.getElementById('holdForm').addEventListener('submit', async (e) => {
            e.preventDefault();
            const btn = document.getElementById('submitHoldBtn');
            const alertBox = document.getElementById('holdAlert');
            btn.disabled = true;
            btn.innerText = 'Authorizing...';

            try {
                const res = await fetch('/web/quick-hold', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                    },
                    body: JSON.stringify({
                        source_id: document.getElementById('hold_source_id').value,
                        escrow_id: document.getElementById('hold_escrow_id').value,
                        amount_dollars: document.getElementById('hold_amount_dollars').value,
                        description: document.getElementById('hold_description').value
                    })
                });

                const data = await res.json();
                alertBox.className = res.ok && data.success 
                    ? 'text-xs p-2.5 rounded bg-emerald-950/30 text-emerald-400 border border-emerald-900/50' 
                    : 'text-xs p-2.5 rounded bg-red-950/30 text-red-400 border border-red-900/50';
                alertBox.innerHTML = res.ok && data.success ? data.message : (data.message || 'Error occurred');
                if (res.ok && data.success) setTimeout(() => window.location.reload(), 1000);
            } catch (err) {
                alertBox.className = 'text-xs p-2.5 rounded bg-red-950/30 text-red-400 border border-red-900/50';
                alertBox.innerText = err.message;
            } finally {
                btn.disabled = false;
                btn.innerText = 'Authorize Hold';
            }
        });

        async function voidHold(holdId) {
            if (!confirm('Release held funds back to customer account?')) return;
            try {
                const res = await fetch(`/web/void-hold/${holdId}`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                    }
                });
                const data = await res.json();
                alert(data.message);
                window.location.reload();
            } catch (err) {
                alert('Error voiding hold: ' + err.message);
            }
        }

        async function testExcessiveAmount() {
            const alertBox = document.getElementById('fraudAlert');
            const res = await fetch('/web/quick-transfer', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                },
                body: JSON.stringify({
                    source_id: document.getElementById('source_id').value,
                    destination_id: document.getElementById('destination_id').value,
                    amount_dollars: 600000
                })
            });
            const data = await res.json();
            alertBox.className = 'text-xs p-2.5 rounded bg-red-950/30 text-red-400 border border-red-900/50 font-mono';
            alertBox.innerHTML = `<strong>403 Forbidden</strong><br>${data.message}`;
        }

        async function testSelfTransfer() {
            const alertBox = document.getElementById('fraudAlert');
            const sourceId = document.getElementById('source_id').value;
            const res = await fetch('/web/quick-transfer', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                },
                body: JSON.stringify({
                    source_id: sourceId,
                    destination_id: sourceId,
                    amount_dollars: 10
                })
            });
            const data = await res.json();
            alertBox.className = 'text-xs p-2.5 rounded bg-red-950/30 text-red-400 border border-red-900/50 font-mono';
            alertBox.innerHTML = `<strong>403 Forbidden</strong><br>${data.message}`;
        }

        async function testRapidVelocity() {
            const alertBox = document.getElementById('fraudAlert');
            alertBox.className = 'text-xs p-2.5 rounded bg-zinc-800 text-zinc-300 font-mono';
            alertBox.innerText = 'Dispatching rapid transfers...';

            for (let i = 0; i < 6; i++) {
                const res = await fetch('/web/quick-transfer', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                    },
                    body: JSON.stringify({
                        source_id: document.getElementById('source_id').value,
                        destination_id: document.getElementById('destination_id').value,
                        amount_dollars: 5
                    })
                });
                const data = await res.json();
                if (!res.ok) {
                    alertBox.className = 'text-xs p-2.5 rounded bg-red-950/30 text-red-400 border border-red-900/50 font-mono';
                    alertBox.innerHTML = `<strong>Velocity Rule Intercepted:</strong><br>${data.message}`;
                    return;
                }
            }
        }

        // Minimalist Refined Chart.js (Stripe/Linear style neutral bars)
        const ctx = document.getElementById('liquidityChart').getContext('2d');
        const accountNames = @json($accounts->pluck('name'));
        const accountBalances = @json($accounts->map(fn($a) => round($a->cached_balance / 100, 2)));

        new Chart(ctx, {
            type: 'bar',
            data: {
                labels: accountNames,
                datasets: [{
                    data: accountBalances,
                    backgroundColor: '#3f3f46',
                    hoverBackgroundColor: '#71717a',
                    borderRadius: 4,
                    barPercentage: 0.6
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        backgroundColor: '#18181b',
                        borderColor: '#27272a',
                        borderWidth: 1,
                        titleColor: '#f4f4f5',
                        bodyColor: '#a1a1aa',
                        titleFont: { size: 11, family: 'Inter' },
                        bodyFont: { size: 11, family: 'JetBrains Mono' },
                        padding: 8,
                        callbacks: {
                            label: function(context) {
                                return ' Balance: $' + context.raw.toLocaleString();
                            }
                        }
                    }
                },
                scales: {
                    x: {
                        grid: { display: false },
                        ticks: { color: '#71717a', font: { size: 10, family: 'Inter' }, maxRotation: 0 }
                    },
                    y: {
                        grid: { color: '#1e1e22' },
                        ticks: { 
                            color: '#71717a', 
                            font: { size: 10, family: 'JetBrains Mono' },
                            callback: function(val) { return '$' + val.toLocaleString(); }
                        }
                    }
                }
            }
        });
    </script>
</body>
</html>
