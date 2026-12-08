'use strict';
(() => {
    const $ = (id) => document.getElementById(id);
    const escape = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const money = (minor, currency = 'USD') => new Intl.NumberFormat('en-US', {style:'currency', currency}).format(Number(minor) / 100);
    const date = (value) => new Intl.DateTimeFormat('en-US', {month:'short', day:'numeric', hour:'2-digit', minute:'2-digit'}).format(new Date(value));
    const roleLabel = {wallet:'Customer wallet', merchant:'Merchant wallet', clearing:'Liquidity clearing', escrow:'Reserved funds', fee:'Collected FX fees'};
    const safeId = (id) => encodeURIComponent(id);
    const usdWallets = () => state.accounts.filter(a => a.currency === 'USD' && ['wallet','merchant'].includes(a.role));
    const named = (person, currency = 'USD') => state.accounts.find(a => a.person === person && a.currency === currency);
    let state = window.__QUORUM_STATE__;
    let activeTab = 'transfer';
    let busy = false;
    let toastTimer;
    let quoteTimer;
    let quoteVersion = 0;
    const retryKeys = new Map();
    let completed = new Set();
    try { completed = new Set(JSON.parse(sessionStorage.getItem('quorum-tour') || '[]')); } catch (_) { /* Storage is optional. */ }

    function announce(message) {
        $('toast').textContent = message;
        $('toast').hidden = false;
        clearTimeout(toastTimer);
        toastTimer = setTimeout(() => $('toast').hidden = true, 5000);
    }

    async function request(path, body, keyed = true) {
        const signature = path + JSON.stringify(body);
        const headers = {'Accept':'application/json'};
        if (body !== undefined) {
            headers['Content-Type'] = 'application/json';
            headers['X-CSRF-TOKEN'] = document.querySelector('meta[name="csrf-token"]').content;
            if (keyed) {
                if (!retryKeys.has(signature)) retryKeys.set(signature, crypto.randomUUID());
                headers['X-Idempotency-Key'] = retryKeys.get(signature);
            }
        }
        const response = await fetch(path, {method:body === undefined ? 'GET' : 'POST', headers, credentials:'same-origin', body:body === undefined ? undefined : JSON.stringify(body)});
        let data;
        try { data = await response.json(); } catch (_) { throw new Error('The server could not complete this request. Please try again.'); }
        if (response.status < 500) retryKeys.delete(signature);
        if (!response.ok) {
            const validation = data.errors ? Object.values(data.errors).flat()[0] : null;
            const message = validation || data.message || data.error || 'Request could not be completed.';
            const error = new Error(message);
            error.status = response.status;
            throw error;
        }
        return data;
    }

    function options(id, accounts, fallback) {
        const select = $(id);
        const previous = select.value;
        select.innerHTML = accounts.map(a => `<option value="${escape(a.id)}">${escape(a.name)} · ${a.currency}</option>`).join('');
        select.value = accounts.some(a => a.id === previous) ? previous : (fallback?.id || accounts[0]?.id || '');
    }

    function render() {
        const alice = named('Alice');
        const bob = named('Bob');
        const wallets = state.accounts.filter(a => a.currency === 'USD' && ['wallet','merchant'].includes(a.role));
        const activeHolds = state.holds.filter(h => h.active);
        const healthy = state.audit.is_healthy && state.accounts.every(a => a.healthy);
        $('hero-alice').textContent = money(alice?.balance || 0);
        $('hero-bob').textContent = money(bob?.balance || 0);
        $('metric-wallets').textContent = money(wallets.reduce((sum,a) => sum + a.balance, 0));
        $('metric-journals').textContent = state.journal_count;
        $('nav-count').textContent = state.journal_count;
        $('metric-entries').textContent = `${state.entry_count} ledger entries`;
        $('metric-held').textContent = money(state.accounts.filter(a => a.role === 'escrow' && a.currency === 'USD').reduce((sum,a) => sum+a.balance,0));
        $('metric-holds').textContent = `${activeHolds.length} active reservation${activeHolds.length === 1 ? '' : 's'}`;
        $('hold-count').textContent = activeHolds.length;
        $('metric-health').innerHTML = healthy ? 'Balanced <span>↗</span>' : 'Mismatch';
        $('metric-health').classList.toggle('danger', !healthy);
        $('metric-audit').textContent = healthy ? 'Debits, credits & cached balances agree' : 'Inspect the ledger and account balances';
        $('audit-chip').innerHTML = `<span class="status-dot"></span>${healthy ? 'Ledger balanced' : 'Audit discrepancy'}`;
        $('audit-chip').classList.toggle('danger', !healthy);
        $('last-updated').textContent = `Last synced ${date(state.updated_at)}`;
        options('transfer-source', wallets, alice);
        options('transfer-destination', wallets, bob);
        options('hold-source', wallets.filter(a => a.role === 'wallet'), alice);
        options('exchange-source', wallets.filter(a => a.role === 'wallet'), alice);
        options('exchange-destination', state.accounts.filter(a => a.role === 'wallet' && a.currency === 'EUR'), named('Bob','EUR'));
        options('capture-destination', wallets, state.accounts.find(a => a.role === 'merchant'));
        syncAvailable();
        renderHolds();
        renderJournals();
        renderAccounts();
        renderProgress();
    }

    function syncAvailable() {
        const account = state.accounts.find(a => a.id === $('transfer-source').value);
        $('transfer-available').textContent = account ? `${money(account.balance, account.currency)} available in this wallet` : 'Choose a wallet';
    }

    function renderProgress() {
        $('tour-progress').textContent = `${completed.size} of 3 explored`;
        document.querySelectorAll('[data-scenario]').forEach(button => {
            const done = completed.has(button.dataset.scenario);
            button.classList.toggle('completed', done);
            button.querySelector('.tour-check').textContent = done ? '✓' : '↗';
        });
    }

    function markDone(step) {
        completed.add(step);
        try { sessionStorage.setItem('quorum-tour', JSON.stringify([...completed])); } catch (_) {}
        renderProgress();
    }

    function renderHolds() {
        const visible = [...state.holds.filter(h => h.active), ...state.holds.filter(h => !h.active)].slice(0,4);
        $('holds-list').innerHTML = visible.length ? visible.map(hold => {
            const account = state.accounts.find(a => a.id === hold.account_id);
            const label = hold.active ? 'Reserved' : hold.status === 'captured' ? 'Captured' : hold.status === 'expired' ? 'Expired' : 'Released';
            return `<article class="reservation"><div class="reservation-top"><span class="reservation-icon" aria-hidden="true">⌑</span><div class="reservation-title"><strong>${escape(hold.description)}</strong><small>${escape(account?.name)} · USD escrow</small></div><span class="badge ${hold.active ? 'active' : ''}">${label}</span></div><div class="reservation-amount">${money(hold.amount, hold.currency)}<span>${hold.active ? 'held in escrow' : 'original reservation'}</span></div>${hold.active ? `<div class="reservation-actions"><button class="button button-primary" data-capture="${escape(hold.id)}">Capture payment ↗</button><button class="button button-secondary" data-release="${escape(hold.id)}">Release funds</button></div>` : `<div class="reservation-settled">✓ ${hold.status === 'captured' ? 'Payment settled. Remainder refunded if applicable.' : 'Funds returned to the customer.'} <button class="table-link" data-inspect="${escape(hold.capture_journal_id || hold.void_journal_id || hold.journal_id)}">View journal ↗</button></div>`}</article>`;
        }).join('') : '<p class="empty">No reservations yet. Reserve funds to start.</p>';
    }

    function renderJournals() {
        const search = $('journal-search').value.toLowerCase();
        const type = $('journal-type').value;
        document.querySelectorAll('[data-journal-table]').forEach(container => {
            const recent = container.dataset.journalTable === 'recent';
            const journals = recent ? state.journals.slice(0,6) : state.journals.filter(j => (type === 'all' || j.type === type) && `${j.reference} ${j.description}`.toLowerCase().includes(search));
            container.innerHTML = journals.length ? `<table><thead><tr><th>Transaction</th><th>Type</th><th>Amount</th><th>Integrity</th><th>Time</th><th><span class="sr-only">Details</span></th></tr></thead><tbody>${journals.map(j => `<tr><td><span class="journal-desc">${escape(j.description)}</span><span class="journal-ref">${escape(j.reference)}</span></td><td><span class="badge ${escape(j.type)}">${escape(j.type)}</span></td><td class="money">${j.currency} ${money(j.amount,j.currency)}</td><td><span class="badge ${j.balanced ? '' : 'active'}">${j.balanced ? '✓ Balanced' : 'Mismatch'}</span></td><td>${date(j.created_at)}</td><td><button class="table-link" data-inspect="${escape(j.id)}" aria-label="Inspect ${escape(j.reference)}">Inspect ↗</button></td></tr>`).join('')}</tbody></table>` : '<p class="empty">No journals match these filters.</p>';
        });
    }

    function renderAccounts() {
        const wallets = state.accounts.filter(a => ['wallet','merchant'].includes(a.role));
        $('wallet-cards').innerHTML = wallets.map(a => `<article class="wallet-card"><div class="wallet-top"><span class="avatar ${a.person === 'Bob' ? 'bob' : 'alice'}">${escape(a.person.slice(0,2).toUpperCase())}</span><div><strong>${escape(a.name)}</strong><small>${roleLabel[a.role]} · ${a.currency}</small></div></div><div class="wallet-balance">${money(a.balance,a.currency)}</div><small>${a.healthy ? '✓ Reconciled with ledger' : 'Balance mismatch'}</small><button class="table-link" data-statement="${escape(a.id)}">Open account statement ↗</button></article>`).join('');
        const system = state.accounts.filter(a => !['wallet','merchant'].includes(a.role));
        $('system-accounts').innerHTML = `<table><thead><tr><th>Account</th><th>Purpose</th><th>Balance</th><th>Audit</th><th>Statement</th></tr></thead><tbody>${system.map(a => `<tr><td>${escape(a.name)}<span class="journal-ref">${escape(a.number)}</span></td><td>${roleLabel[a.role]}</td><td class="money">${a.currency} ${money(a.balance,a.currency)}</td><td>${a.healthy ? '✓ Reconciled' : 'Mismatch'}</td><td><button class="table-link" data-statement="${escape(a.id)}">View statement ↗</button></td></tr>`).join('')}</tbody></table>`;
    }

    function navigate(section, focus = true) {
        document.querySelectorAll('[data-section]').forEach(el => el.hidden = el.dataset.section !== section);
        document.querySelectorAll('[data-nav]').forEach(el => {
            const active = el.dataset.nav === section;
            el.classList.toggle('active', active);
            if (active) el.setAttribute('aria-current','page'); else el.removeAttribute('aria-current');
        });
        $('page-label').textContent = {overview:'Overview', activity:'Journal explorer', accounts:'Accounts & statements'}[section];
        if (focus) { $('main').focus({preventScroll:true}); window.scrollTo({top:0, behavior:'instant'}); }
    }

    function selectTab(tab, focus = false) {
        activeTab = tab;
        document.querySelectorAll('[data-tab]').forEach(button => {
            const active = button.dataset.tab === tab;
            button.setAttribute('aria-selected',String(active));
            button.tabIndex = active ? 0 : -1;
            $('pane-'+button.dataset.tab).hidden = !active;
            if (active && focus) button.focus();
        });
        $('operation-result').hidden = true;
        if (tab === 'exchange') getQuote();
    }

    function scenario(step) {
        navigate('overview',false);
        selectTab(step);
        const alice = named('Alice');
        if (step === 'transfer') {
            $('transfer-source').value = alice.id;
            $('transfer-destination').value = named('Bob').id;
            $('transfer-amount').value = '75.00';
        } else if (step === 'hold') {
            $('hold-source').value = alice.id;
            $('hold-amount').value = '200.00';
        } else {
            $('exchange-source').value = alice.id;
            $('exchange-destination').value = named('Bob','EUR').id;
            $('exchange-amount').value = '100.00';
            getQuote();
        }
        syncAvailable();
        $('playground').scrollIntoView({behavior:matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth', block:'start'});
        $(step+'-amount').focus({preventScroll:true});
    }

    function resultMessage(message, journalIds = [], error = false) {
        const result = $('operation-result');
        result.hidden = false;
        result.classList.toggle('error',error);
        result.innerHTML = `<strong>${error ? 'Request declined — no money moved' : '✓ Committed to the ledger'}</strong><span>${escape(message)}</span>${journalIds.length ? `<button class="text-button" id="inspect-result">Inspect ${journalIds.length > 1 ? 'the balanced journals' : 'the balanced journal'} ↗</button>` : ''}`;
        if (journalIds.length) $('inspect-result').addEventListener('click', () => openJournals(journalIds));
    }

    async function mutate(path, body, onSuccess, errorTarget) {
        if (busy) return;
        busy = true;
        document.querySelectorAll('button[type="submit"], [data-release], #reset-confirm, #insufficient-test').forEach(b => b.disabled = true);
        const submit = document.activeElement;
        const oldLabel = submit?.tagName === 'BUTTON' ? submit.textContent : null;
        if (oldLabel && submit.type === 'submit') submit.textContent = 'Committing…';
        try {
            const data = await request(path,body);
            if (data.state) { state = data.state; render(); }
            onSuccess(data);
        } catch (error) {
            const message = error.message || 'Connection interrupted. Try the same action again to safely retry.';
            if (errorTarget) { $(errorTarget).hidden = false; $(errorTarget).textContent = message; }
            else {
                const title = error.status && error.status < 500 ? 'Request declined — no money moved' : 'Result unavailable — retry to confirm';
                resultMessage(message,[],true);
                $('operation-result').querySelector('strong').textContent = title;
            }
        } finally {
            busy = false;
            if (oldLabel && submit?.type === 'submit') submit.textContent = oldLabel;
            document.querySelectorAll('button[type="submit"], [data-release], #reset-confirm, #insufficient-test').forEach(b => b.disabled = false);
        }
    }

    async function getQuote() {
        const version = ++quoteVersion;
        const amount = $('exchange-amount').value;
        $('exchange-quote').innerHTML = '<span>Calculating with the current rate…</span>';
        try {
            const quote = await request('/demo/fx-quote',{amount},false);
            if (version !== quoteVersion) return;
            $('exchange-quote').innerHTML = `<div class="quote-row"><span>Exchange rate</span><strong>1 USD = ${escape(quote.rate)} EUR</strong></div><div class="quote-row"><span>Conversion fee · ${escape(quote.fee_percentage)}%</span><strong>${money(quote.fee_amount)}</strong></div><div class="quote-row total"><span>Bob receives</span><strong>${money(quote.target_amount,'EUR')}</strong></div>`;
        } catch (error) {
            if (version !== quoteVersion) return;
            $('exchange-quote').textContent = error.message;
        }
    }

    function showDialog(id) { if (!$(id).open) $(id).showModal(); }

    async function openJournals(ids) {
        $('inspector-eyebrow').textContent = 'JOURNAL DETAIL';
        $('inspector-title').textContent = 'Both sides of the story';
        $('inspector-content').innerHTML = '<p class="empty">Loading journal…</p>';
        showDialog('inspector');
        try {
            const journals = await Promise.all(ids.map(id => state.journals.find(j => j.id === id) || request('/demo/journals/'+safeId(id))));
            const choose = (index) => {
                const j = journals[index];
                const debit = j.entries.filter(e => e.direction === 'debit').reduce((s,e) => s+e.amount,0);
                const credit = j.entries.filter(e => e.direction === 'credit').reduce((s,e) => s+e.amount,0);
                $('inspector-content').innerHTML = `${journals.length > 1 ? `<div class="detail-tabs">${journals.map((item,i) => `<button class="${i === index ? 'active' : ''}" data-detail-index="${i}">${i+1}. ${escape(item.type)} · ${item.currency}</button>`).join('')}</div>` : ''}<span class="badge ${escape(j.type)}">${escape(j.type)}</span><div class="detail-amount">${j.currency} ${money(j.amount,j.currency)}</div><div class="detail-ref">${escape(j.reference)}</div><div class="detail-meta"><span>${date(j.created_at)}</span><span>${j.entries.length} entries · ${j.balanced ? 'Balanced' : 'Mismatch'}</span></div><p class="detail-description">${escape(j.description)}</p><div class="table-scroll"><table class="entry-table"><thead><tr><th>Account</th><th>Debit</th><th>Credit</th><th>Balance after entry</th></tr></thead><tbody>${j.entries.map(e => `<tr><td>${escape(e.account_name)}</td><td class="money debit">${e.direction === 'debit' ? money(e.amount,j.currency) : '—'}</td><td class="money credit">${e.direction === 'credit' ? money(e.amount,j.currency) : '—'}</td><td class="money">${money(e.running_balance,j.currency)}</td></tr>`).join('')}</tbody></table></div><div class="reconciliation"><span>${debit === credit ? '✓ Journal reconciled' : 'Journal mismatch'}</span><strong>Debits ${money(debit,j.currency)} = Credits ${money(credit,j.currency)}</strong></div><p class="detail-footnote">In this demo, wallet accounts are assets. A debit increases an asset balance; a credit decreases it. Entries and balances commit in one database transaction.</p>`;
                $('inspector-content').querySelectorAll('[data-detail-index]').forEach(button => button.addEventListener('click', () => choose(Number(button.dataset.detailIndex))));
            };
            choose(0);
        } catch (error) { $('inspector-content').innerHTML = `<p class="notice error">${escape(error.message)}</p>`; }
    }

    async function openStatement(id) {
        const account = state.accounts.find(a => a.id === id);
        if (!account) return;
        $('inspector-eyebrow').textContent = 'ACCOUNT STATEMENT';
        $('inspector-title').textContent = account.name;
        $('inspector-content').innerHTML = '<p class="empty">Loading statement…</p>';
        showDialog('inspector');
        try {
            const statement = await request('/demo/accounts/'+safeId(id)+'/statement');
            $('inspector-content').innerHTML = `<span class="outline-pill">${account.currency} · ${roleLabel[account.role]}</span><div class="detail-amount">${money(account.balance,account.currency)}</div><p class="detail-ref">${escape(account.number)}</p><div class="detail-meta"><span>Current recorded balance</span><span>Latest 50 entries</span></div>${statement.entries.length ? `<div class="table-scroll"><table class="entry-table"><thead><tr><th>Movement</th><th>Debit</th><th>Credit</th><th>Balance</th><th>Journal</th></tr></thead><tbody>${statement.entries.map(e => `<tr><td><span class="journal-desc">${escape(e.description)}</span><span class="journal-ref">${date(e.created_at)}</span></td><td class="money">${e.direction === 'debit' ? money(e.amount,account.currency) : '—'}</td><td class="money">${e.direction === 'credit' ? money(e.amount,account.currency) : '—'}</td><td class="money">${money(e.balance,account.currency)}</td><td><button class="table-link" data-inspect="${escape(e.journal_id)}">Inspect ↗</button></td></tr>`).join('')}</tbody></table></div>` : '<p class="empty">No movements yet. Try a transfer or exchange to fund this wallet.</p>'}`;
        } catch (error) { $('inspector-content').innerHTML = `<p class="notice error">${escape(error.message)}</p>`; }
    }

    function openCapture(id) {
        const hold = state.holds.find(h => h.id === id);
        if (!hold?.active) return;
        $('capture-hold').value = id;
        $('capture-amount').value = (Math.min(15000,hold.amount)/100).toFixed(2);
        $('capture-summary').textContent = `${hold.description} · ${money(hold.amount,hold.currency)} reserved.`;
        $('capture-error').hidden = true;
        updateRefund();
        showDialog('capture-dialog');
    }

    function updateRefund() {
        const hold = state.holds.find(h => h.id === $('capture-hold').value);
        const value = $('capture-amount').value;
        const parts = value.split('.');
        const minor = /^\d+(\.\d{1,2})?$/.test(value) ? Number(parts[0])*100 + Number((parts[1] || '').padEnd(2,'0')) : NaN;
        const valid = hold && minor > 0 && minor <= hold.amount;
        $('capture-refund').classList.toggle('invalid', !valid);
        $('capture-refund').textContent = valid ? `${money(hold.amount-minor)} will return to the customer wallet.` : 'Enter a positive amount no greater than the reservation.';
    }

    document.addEventListener('click', event => {
        const button = event.target.closest('button');
        if (!button) return;
        if (button.dataset.nav) navigate(button.dataset.nav);
        if (button.dataset.go) navigate(button.dataset.go);
        if (button.dataset.tab) selectTab(button.dataset.tab);
        if (button.dataset.scenario) scenario(button.dataset.scenario);
        if (button.dataset.close) $(button.dataset.close).close();
        if (button.dataset.inspect) openJournals([button.dataset.inspect]);
        if (button.dataset.statement) openStatement(button.dataset.statement);
        if (button.dataset.capture) openCapture(button.dataset.capture);
        if (button.dataset.release) mutate('/demo/holds/'+safeId(button.dataset.release)+'/release',{}, data => { resultMessage(data.message,data.journal_ids); announce('Reservation released. Funds returned.'); });
    });
    document.querySelector('.tab-list').addEventListener('keydown', event => {
        const tabs = ['transfer','hold','exchange'];
        if (!['ArrowLeft','ArrowRight','Home','End'].includes(event.key)) return;
        event.preventDefault();
        const current = tabs.indexOf(activeTab);
        const next = event.key === 'Home' ? 0 : event.key === 'End' ? 2 : (current+(event.key === 'ArrowRight' ? 1 : 2))%3;
        selectTab(tabs[next],true);
    });
    document.querySelectorAll('[data-form]').forEach(form => form.addEventListener('submit', event => {
        event.preventDefault();
        const tab = form.dataset.form;
        const path = {transfer:'/demo/transfer',hold:'/demo/holds',exchange:'/demo/exchange'}[tab];
        mutate(path,Object.fromEntries(new FormData(form)),data => {
            resultMessage(data.message,data.journal_ids);
            if (tab !== 'hold') markDone(tab);
            announce(tab === 'hold' ? 'Funds reserved. Try capturing USD 150 next.' : 'Committed. Open the journal to inspect the entries.');
            if (tab === 'exchange') getQuote();
        });
    }));
    $('capture-form').addEventListener('submit', event => {
        event.preventDefault();
        $('capture-error').hidden = true;
        mutate('/demo/holds/'+safeId($('capture-hold').value)+'/capture',Object.fromEntries(new FormData(event.currentTarget)),data => {
            $('capture-dialog').close();
            markDone('hold');
            resultMessage(data.message,data.journal_ids);
            announce('Payment settled. The remainder was refunded.');
            openJournals(data.journal_ids);
        },'capture-error');
    });
    $('reset-open').addEventListener('click', () => { $('reset-error').hidden = true; showDialog('reset-dialog'); });
    $('reset-confirm').addEventListener('click', () => {
        $('reset-error').hidden = true;
        mutate('/demo/reset',{confirmation:'RESET'},data => {
            completed.clear();
            try { sessionStorage.removeItem('quorum-tour'); } catch (_) {}
            retryKeys.clear();
            render();
            $('reset-dialog').close();
            $('operation-result').hidden = true;
            selectTab('transfer');
            $('transfer-amount').value = '75.00';
            $('hold-amount').value = '200.00';
            $('exchange-amount').value = '100.00';
            navigate('overview');
            announce(data.message);
        },'reset-error');
    });
    $('insufficient-test').addEventListener('click', () => {
        const source = state.accounts.find(a => a.id === $('transfer-source').value);
        const destination = usdWallets().find(a => a.id !== source.id);
        const amount = ((source.balance+10000)/100).toFixed(2);
        mutate('/demo/transfer',{source_id:source.id,destination_id:destination.id,amount},data => resultMessage(data.message,data.journal_ids));
    });
    $('start-tour').addEventListener('click', () => scenario('transfer'));
    $('transfer-source').addEventListener('change',syncAvailable);
    $('capture-amount').addEventListener('input',updateRefund);
    $('exchange-amount').addEventListener('input', () => { clearTimeout(quoteTimer); quoteTimer = setTimeout(getQuote,300); });
    $('journal-search').addEventListener('input',renderJournals);
    $('journal-type').addEventListener('change',renderJournals);
    document.querySelectorAll('dialog').forEach(dialog => dialog.addEventListener('click', event => { if (event.target === dialog) { const bounds = dialog.getBoundingClientRect(); if (event.clientX < bounds.left || event.clientX > bounds.right || event.clientY < bounds.top || event.clientY > bounds.bottom) dialog.close(); } }));
    render();
})();
