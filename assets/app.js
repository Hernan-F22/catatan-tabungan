(() => {
  'use strict';

  const configEl = document.getElementById('app-config');
  if (!configEl) return;
  const CONFIG = JSON.parse(configEl.textContent || '{}');

  const PRICE_PER_GALLON = 5000;
  const ORTU_DEFAULT_AMOUNT = 20000;
  const SMOKE_MILESTONES = [
    { sec: 20 * 60, label: '20 Menit', desc: 'Detak jantung & tekanan darah mulai normal' },
    { sec: 12 * 3600, label: '12 Jam', desc: 'Karbon monoksida darah turun normal' },
    { sec: 24 * 3600, label: '24 Jam', desc: 'Risiko serangan jantung mulai menurun' },
    { sec: 48 * 3600, label: '48 Jam', desc: 'Indra penciuman & pengecap membaik' },
    { sec: 72 * 3600, label: '72 Jam', desc: 'Nikotin bersih dari tubuh, napas lebih lega' },
    { sec: 14 * 86400, label: '2 Minggu', desc: 'Sirkulasi darah & fungsi paru meningkat' },
    { sec: 30 * 86400, label: '1 Bulan', desc: 'Batuk & sesak berkurang signifikan' },
    { sec: 90 * 86400, label: '3 Bulan', desc: 'Kapasitas paru-paru meningkat jauh lebih kuat' },
    { sec: 365 * 86400, label: '1 Tahun', desc: 'Risiko penyakit jantung koroner turun 50%' },
  ];

  const state = {
    transactions: [],
    targets: [],
    mutations: [],
    goldSummary: null,
    totalNetAllTime: 0,
    filterMonth: CONFIG.currentMonth || '',
    filterSource: '',
    filterStartDate: '',
    filterEndDate: '',
    monthOptionsInitialized: false,
    isCustomQuickDate: false,
    smokeProfile: null,
    smokeFetchedAtMs: 0,
    cravingIntervalId: null,
    cravingSecondsLeft: 180,
    lineChart: null,
    doughnutChart: null,
  };

  const el = {
    toastContainer: document.getElementById('toast-container'),
    kpiTotalNet: document.getElementById('kpi-total-net'),
    kpiPocketTotal: document.getElementById('kpi-pocket-total'),
    kpiPocketCount: document.getElementById('kpi-pocket-count'),
    kpiGoldValue: document.getElementById('kpi-gold-value'),
    kpiGoldGrams: document.getElementById('kpi-gold-grams'),
    kpiMonthNet: document.getElementById('kpi-month-net'),
    kpiMonthLabel: document.getElementById('kpi-month-label'),

    quickDate: document.getElementById('quick-date'),
    realtimeClock: document.getElementById('realtime-clock'),
    btnResetToday: document.getElementById('btn-reset-today'),
    quickOrtuForm: document.getElementById('quick-ortu-form'),
    quickOrtuAmount: document.getElementById('quick-ortu-amount'),
    quickOrtuExpense: document.getElementById('quick-ortu-expense'),
    btnQuickOrtu: document.getElementById('btn-quick-ortu'),
    quickDepotForm: document.getElementById('quick-depot-form'),
    gallonPicker: document.getElementById('gallon-picker'),
    quickGallonQty: document.getElementById('quick-gallon-qty'),
    quickExpense: document.getElementById('quick-expense'),
    quickNote: document.getElementById('quick-note'),
    previewGross: document.getElementById('preview-gross'),
    previewExpense: document.getElementById('preview-expense'),
    previewNet: document.getElementById('preview-net'),

    // Multi-Kantong
    targetsContainer: document.getElementById('targets-container'),
    mutationsTbody: document.getElementById('mutations-tbody'),
    btnOpenTargetModal: document.getElementById('btn-open-target-modal'),
    btnOpenTransferModal: document.getElementById('btn-open-transfer-modal'),
    targetModal: document.getElementById('target-modal'),
    targetModalTitle: document.getElementById('target-modal-title'),
    targetForm: document.getElementById('target-form'),
    targetId: document.getElementById('target-id'),
    targetTitle: document.getElementById('target-title'),
    targetCategory: document.getElementById('target-category'),
    targetAmount: document.getElementById('target-amount'),
    targetDeadline: document.getElementById('target-deadline'),

    pocketMutModal: document.getElementById('pocket-mut-modal'),
    pocketMutForm: document.getElementById('pocket-mut-form'),
    pmModalTitle: document.getElementById('pm-modal-title'),
    pmAction: document.getElementById('pm-action'),
    pmTargetId: document.getElementById('pm-target-id'),
    pmPocketInfo: document.getElementById('pm-pocket-info'),
    pmDate: document.getElementById('pm-date'),
    pmAmount: document.getElementById('pm-amount'),
    pmReasonLabel: document.getElementById('pm-reason-label'),
    pmReason: document.getElementById('pm-reason'),
    pmPinGroup: document.getElementById('pm-pin-group'),
    pmPin: document.getElementById('pm-pin'),
    pmNote: document.getElementById('pm-note'),

    transferModal: document.getElementById('transfer-modal'),
    transferForm: document.getElementById('transfer-form'),
    trFrom: document.getElementById('tr-from'),
    trTo: document.getElementById('tr-to'),
    trDate: document.getElementById('tr-date'),
    trAmount: document.getElementById('tr-amount'),
    trReason: document.getElementById('tr-reason'),
    trPinGroup: document.getElementById('tr-pin-group'),
    trPin: document.getElementById('tr-pin'),

    lockModal: document.getElementById('lock-modal'),
    lockForm: document.getElementById('lock-form'),
    lockModalTitle: document.getElementById('lock-modal-title'),
    lockTargetId: document.getElementById('lock-target-id'),
    lockAction: document.getElementById('lock-action'),
    lockInfo: document.getElementById('lock-info'),
    lockPinLabel: document.getElementById('lock-pin-label'),
    lockPin: document.getElementById('lock-pin'),
    lockDateGroup: document.getElementById('lock-date-group'),
    lockUnlockDate: document.getElementById('lock-unlock-date'),

    // Gold
    goldTotalGrams: document.getElementById('gold-total-grams'),
    goldAvgBuy: document.getElementById('gold-avg-buy'),
    goldCurrentValue: document.getElementById('gold-current-value'),
    goldProfitLoss: document.getElementById('gold-profit-loss'),
    buybackForm: document.getElementById('buyback-form'),
    goldBuybackInput: document.getElementById('gold-buyback-input'),
    goldTbody: document.getElementById('gold-tbody'),
    btnOpenGoldModal: document.getElementById('btn-open-gold-modal'),
    goldModal: document.getElementById('gold-modal'),
    goldForm: document.getElementById('gold-form'),
    goldDate: document.getElementById('gold-date'),
    goldType: document.getElementById('gold-type'),
    goldGrams: document.getElementById('gold-grams'),
    goldPrice: document.getElementById('gold-price'),
    goldTotalPreview: document.getElementById('gold-total-preview'),
    goldPlatform: document.getElementById('gold-platform'),
    goldNote: document.getElementById('gold-note'),

    // Transactions & Filters
    filterMonth: document.getElementById('filter-month'),
    filterSource: document.getElementById('filter-source'),
    filterStartDate: document.getElementById('filter-start-date'),
    filterEndDate: document.getElementById('filter-end-date'),
    btnExportCsv: document.getElementById('btn-export-csv'),
    btnExportMutCsv: document.getElementById('btn-export-mut-csv'),
    btnExportGoldCsv: document.getElementById('btn-export-gold-csv'),
    txTbody: document.getElementById('transactions-tbody'),
    filteredCount: document.getElementById('filtered-count'),
    filteredGallons: document.getElementById('filtered-gallons'),
    filteredGross: document.getElementById('filtered-gross'),
    filteredExpense: document.getElementById('filtered-expense'),
    filteredNet: document.getElementById('filtered-net'),

    btnOpenTxModal: document.getElementById('btn-open-tx-modal'),
    txModal: document.getElementById('tx-modal'),
    txModalTitle: document.getElementById('tx-modal-title'),
    txForm: document.getElementById('tx-form'),
    txId: document.getElementById('tx-id'),
    txDate: document.getElementById('tx-date'),
    txSource: document.getElementById('tx-source'),
    txDepotFields: document.getElementById('tx-depot-fields'),
    txGallonQty: document.getElementById('tx-gallon-qty'),
    txPricePerGallon: document.getElementById('tx-price-per-gallon'),
    txGrossAmount: document.getElementById('tx-gross-amount'),
    txExpenseAmount: document.getElementById('tx-expense-amount'),
    txModalNetPreview: document.getElementById('tx-modal-net-preview'),
    txNote: document.getElementById('tx-note'),

    // Audit Logs
    auditTbody: document.getElementById('audit-tbody'),
    btnRefreshAudit: document.getElementById('btn-refresh-audit'),

    // Password Modal
    btnOpenPasswordModal: document.getElementById('btn-open-password-modal'),
    passwordModal: document.getElementById('password-modal'),
    passwordForm: document.getElementById('password-form'),
    currentPassword: document.getElementById('current-password'),
    newPassword: document.getElementById('new-password'),
    confirmNewPassword: document.getElementById('confirm-new-password'),

    // Smoke Free
    smokeEmptyState: document.getElementById('smoke-empty-state'),
    smokeActiveState: document.getElementById('smoke-active-state'),
    smokeHeaderActions: document.getElementById('smoke-header-actions'),
    btnSmokeStart: document.getElementById('btn-smoke-start'),
    btnSmokeEdit: document.getElementById('btn-smoke-edit'),
    btnSmokeRelapse: document.getElementById('btn-smoke-relapse'),
    btnSmokeCraving: document.getElementById('btn-smoke-craving'),
    btnSmokeClaim: document.getElementById('btn-smoke-claim'),
    smokeTimerText: document.getElementById('smoke-timer-text'),
    smokeMotivationText: document.getElementById('smoke-motivation-text'),
    smokeClaimable: document.getElementById('smoke-claimable'),
    smokeCigsAvoided: document.getElementById('smoke-cigs-avoided'),
    smokeMoneySaved: document.getElementById('smoke-money-saved'),
    smokeDailyCost: document.getElementById('smoke-daily-cost'),
    smokeLongestStreak: document.getElementById('smoke-longest-streak'),
    smokeNextMilestoneTitle: document.getElementById('smoke-next-milestone-title'),
    smokeNextMilestonePct: document.getElementById('smoke-next-milestone-pct'),
    smokeMilestoneBar: document.getElementById('smoke-milestone-bar'),
    smokeMilestonesList: document.getElementById('smoke-milestones-list'),
    smokeModal: document.getElementById('smoke-modal'),
    smokeForm: document.getElementById('smoke-form'),
    smokeQuitAt: document.getElementById('smoke-quit-at'),
    smokePerDay: document.getElementById('smoke-per-day'),
    smokePerPack: document.getElementById('smoke-per-pack'),
    smokePackPrice: document.getElementById('smoke-pack-price'),
    smokeMotivation: document.getElementById('smoke-motivation'),

    cravingModal: document.getElementById('craving-modal'),
    cravingCountdown: document.getElementById('craving-countdown'),
    cravingBreathPhase: document.getElementById('craving-breath-phase'),
    cravingMotivationEcho: document.getElementById('craving-motivation-echo'),
    cravingStreakEcho: document.getElementById('craving-streak-echo'),
    cravingSavedEcho: document.getElementById('craving-saved-echo'),
    btnCravingRestart: document.getElementById('btn-craving-restart'),
  };

  // Formatters
  const rupiahFmt = new Intl.NumberFormat('id-ID');
  function formatRp(value) {
    const num = Number(value) || 0;
    return `${num < 0 ? '-Rp' : 'Rp'}${rupiahFmt.format(Math.abs(Math.round(num)))}`;
  }

  function formatDateId(ymd) {
    if (!ymd) return '-';
    const parts = String(ymd).split('-');
    if (parts.length !== 3) return ymd;
    const months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    return `${parseInt(parts[2], 10)} ${months[parseInt(parts[1], 10) - 1] || parts[1]} ${parts[0]}`;
  }

  function formatMonthId(ym) {
    if (!ym) return 'Semua Bulan';
    const [y, m] = String(ym).split('-');
    const months = [
      'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
      'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
    ];
    return `${months[parseInt(m, 10) - 1] || m} ${y}`;
  }

  function formatMonthShort(ym) {
    if (!ym) return '';
    const [y, m] = String(ym).split('-');
    const months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    return `${months[parseInt(m, 10) - 1] || m} ${String(y).slice(-2)}`;
  }

  function getLocalTodayYmd() {
    const now = new Date();
    return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
  }

  function formatTimeFromTimestamp(ts) {
    if (!ts || typeof ts !== 'string') return '';
    const match = ts.match(/\b(\d{2}:\d{2})(?::\d{2})?/);
    return match ? match[1] : '';
  }

  function formatSourceLabel(source) {
    return source === 'ORTU' ? 'UANG HARIAN' : String(source || '');
  }

  function showToast(message, type = 'success') {
    const toast = document.createElement('div');
    toast.className = `toast toast-${type}`;
    toast.textContent = message;
    el.toastContainer.appendChild(toast);
    setTimeout(() => toast.remove(), 3500);
  }

  async function apiFetch(url, options = {}) {
    const headers = {
      Accept: 'application/json',
      ...(options.headers || {}),
    };
    if (options.method && options.method !== 'GET') {
      headers['Content-Type'] = 'application/json';
      headers['X-CSRF-Token'] = CONFIG.csrfToken;
    }

    const res = await fetch(url, { credentials: 'same-origin', ...options, headers });
    if (res.status === 401) {
      window.location.reload();
      throw new Error('Sesi berakhir, silakan masuk kembali.');
    }

    const data = await res.json().catch(() => ({
      success: false,
      message: 'Respon server tidak valid.',
    }));
    if (!res.ok || !data.success) {
      throw new Error(data.message || 'Permintaan gagal diproses.');
    }
    return data;
  }

  function openModal(modalEl) {
    modalEl.hidden = false;
  }

  function closeModal(modalEl) {
    modalEl.hidden = true;
    if (modalEl === el.cravingModal && state.cravingIntervalId) {
      clearInterval(state.cravingIntervalId);
      state.cravingIntervalId = null;
    }
  }

  document.querySelectorAll('[data-close-modal]').forEach((trigger) => {
    trigger.addEventListener('click', () => {
      const modalEl = document.getElementById(trigger.getAttribute('data-close-modal'));
      if (modalEl) closeModal(modalEl);
    });
  });

  // Real-time clock
  function tickRealTimeClock() {
    const now = new Date();
    const todayYmd = getLocalTodayYmd();
    CONFIG.today = todayYmd;
    CONFIG.currentMonth = todayYmd.slice(0, 7);

    const days = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];
    const months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    const hh = String(now.getHours()).padStart(2, '0');
    const mm = String(now.getMinutes()).padStart(2, '0');
    const ss = String(now.getSeconds()).padStart(2, '0');
    if (el.realtimeClock) {
      el.realtimeClock.textContent = `${days[now.getDay()]}, ${now.getDate()} ${months[now.getMonth()]} ${now.getFullYear()} • ${hh}:${mm}:${ss}`;
    }
    if (!state.isCustomQuickDate && el.quickDate && el.quickDate.value !== todayYmd) {
      el.quickDate.value = todayYmd;
    }
    if (el.btnResetToday) {
      el.btnResetToday.hidden = !state.isCustomQuickDate;
    }
  }

  if (el.quickDate) {
    el.quickDate.addEventListener('change', () => {
      state.isCustomQuickDate = Boolean(el.quickDate.value) && el.quickDate.value !== getLocalTodayYmd();
      el.btnResetToday.hidden = !state.isCustomQuickDate;
    });
  }
  if (el.btnResetToday) {
    el.btnResetToday.addEventListener('click', () => {
      state.isCustomQuickDate = false;
      el.quickDate.value = getLocalTodayYmd();
      el.btnResetToday.hidden = true;
    });
  }

  // Charts (Chart.js CDN)
  function renderGrowthLineChart(series) {
    const canvas = document.getElementById('growth-line-chart');
    if (!canvas || typeof Chart === 'undefined') return;

    const labels = series.map((s) => formatMonthShort(s.month));
    const cumulativeData = series.map((s) => s.cumulative);
    const monthlyData = series.map((s) => s.net);

    if (state.lineChart) {
      state.lineChart.data.labels = labels;
      state.lineChart.data.datasets[0].data = cumulativeData;
      state.lineChart.data.datasets[1].data = monthlyData;
      state.lineChart.update();
      return;
    }

    state.lineChart = new Chart(canvas, {
      type: 'line',
      data: {
        labels,
        datasets: [
          {
            label: 'Saldo Kumulatif (Rp)',
            data: cumulativeData,
            borderColor: '#2563eb',
            backgroundColor: 'rgba(37, 99, 235, 0.12)',
            fill: true,
            tension: 0.3,
            borderWidth: 2.5,
          },
          {
            label: 'Tabungan Bersih Bulanan (Rp)',
            data: monthlyData,
            borderColor: '#059669',
            backgroundColor: 'rgba(5, 150, 105, 0.1)',
            fill: false,
            tension: 0.25,
            borderDash: [5, 5],
            borderWidth: 2,
          },
        ],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: { position: 'bottom' },
          tooltip: {
            callbacks: {
              label: (ctx) => `${ctx.dataset.label}: ${formatRp(ctx.parsed.y)}`,
            },
          },
        },
        scales: {
          y: {
            ticks: {
              callback: (val) => formatRp(val),
            },
          },
        },
      },
    });
  }

  function renderPocketDoughnutChart(targets) {
    const canvas = document.getElementById('pocket-doughnut-chart');
    if (!canvas || typeof Chart === 'undefined') return;

    const withBal = targets.filter((t) => Number(t.current_balance) > 0);
    const labels = withBal.length ? withBal.map((t) => t.title) : ['Belum ada saldo'];
    const data = withBal.length ? withBal.map((t) => Number(t.current_balance)) : [1];
    const palette = ['#2563eb', '#059669', '#f59e0b', '#7c3aed', '#ec4899', '#0ea5e9', '#14b8a6'];
    const colors = withBal.length ? withBal.map((_, i) => palette[i % palette.length]) : ['#e2e8f0'];

    if (state.doughnutChart) {
      state.doughnutChart.data.labels = labels;
      state.doughnutChart.data.datasets[0].data = data;
      state.doughnutChart.data.datasets[0].backgroundColor = colors;
      state.doughnutChart.update();
      return;
    }

    state.doughnutChart = new Chart(canvas, {
      type: 'doughnut',
      data: {
        labels,
        datasets: [{ data, backgroundColor: colors, borderWidth: 1 }],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: { position: 'bottom' },
          tooltip: {
            callbacks: {
              label: (ctx) => (withBal.length ? `${ctx.label}: ${formatRp(ctx.parsed)}` : 'Belum ada saldo di kantong'),
            },
          },
        },
      },
    });
  }

  // Quick Entry Mobile Preset Buttons (+20k, +50k, +100k)
  document.querySelectorAll('.quick-preset-btn').forEach((btn) => {
    btn.addEventListener('click', async () => {
      const amount = Number(btn.getAttribute('data-preset-amount') || 0);
      if (amount <= 0) return;
      btn.disabled = true;
      try {
        await apiFetch(CONFIG.endpoints.transactions, {
          method: 'POST',
          body: JSON.stringify({
            date: el.quickDate.value || CONFIG.today,
            source: 'ORTU',
            gross_amount: amount,
            expense_amount: 0,
            note: `Quick Entry +${formatRp(amount)}`,
          }),
        });
        showToast(`Setoran cepat ${formatRp(amount)} berhasil dicatat!`);
        await refreshAll();
      } catch (err) {
        showToast(err.message, 'error');
      } finally {
        btn.disabled = false;
      }
    });
  });

  // Quick Uang Harian & Depot
  function updateQuickOrtuButton() {
    const amount = Math.max(0, parseInt(el.quickOrtuAmount.value || '0', 10));
    el.btnQuickOrtu.textContent = `+ Uang Harian (${formatRp(amount)})`;
  }
  el.quickOrtuAmount.addEventListener('input', updateQuickOrtuButton);

  el.quickOrtuForm.addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const amount = Math.max(0, parseInt(el.quickOrtuAmount.value || '0', 10));
    const expense = Math.max(0, parseInt(el.quickOrtuExpense.value || '0', 10));
    el.btnQuickOrtu.disabled = true;
    try {
      await apiFetch(CONFIG.endpoints.transactions, {
        method: 'POST',
        body: JSON.stringify({
          date: el.quickDate.value || CONFIG.today,
          source: 'ORTU',
          gross_amount: amount,
          expense_amount: expense,
          note: 'Uang harian',
        }),
      });
      el.quickOrtuExpense.value = '0';
      showToast(`Uang Harian ${formatRp(amount)} berhasil dicatat.`);
      await refreshAll();
    } catch (err) {
      showToast(err.message, 'error');
    } finally {
      el.btnQuickOrtu.disabled = false;
    }
  });

  function updateQuickDepotPreview() {
    const qty = Math.max(0, parseInt(el.quickGallonQty.value || '0', 10));
    const expense = Math.max(0, parseInt(el.quickExpense.value || '0', 10));
    const gross = qty * PRICE_PER_GALLON;
    const net = gross - expense;
    el.previewGross.textContent = formatRp(gross);
    el.previewExpense.textContent = formatRp(expense);
    el.previewNet.textContent = formatRp(net);
    el.previewNet.className = net < 0 ? 'text-danger' : 'text-success';
  }

  el.gallonPicker.addEventListener('click', (ev) => {
    const btn = ev.target.closest('.gallon-btn');
    if (!btn) return;
    el.gallonPicker.querySelectorAll('.gallon-btn').forEach((b) => b.classList.remove('active'));
    btn.classList.add('active');
    el.quickGallonQty.value = btn.getAttribute('data-qty') || '0';
    updateQuickDepotPreview();
  });
  el.quickExpense.addEventListener('input', updateQuickDepotPreview);

  el.quickDepotForm.addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const submitBtn = document.getElementById('btn-quick-depot-submit');
    submitBtn.disabled = true;
    try {
      const qty = Math.max(0, parseInt(el.quickGallonQty.value || '0', 10));
      const expense = Math.max(0, parseInt(el.quickExpense.value || '0', 10));
      await apiFetch(CONFIG.endpoints.transactions, {
        method: 'POST',
        body: JSON.stringify({
          date: el.quickDate.value || CONFIG.today,
          source: 'DEPOT',
          gallon_qty: qty,
          price_per_gallon: PRICE_PER_GALLON,
          expense_amount: expense,
          note: el.quickNote.value.trim(),
        }),
      });
      el.quickExpense.value = '0';
      el.quickNote.value = '';
      updateQuickDepotPreview();
      showToast(`Catatan Depot (${qty} galon) berhasil disimpan.`);
      await refreshAll();
    } catch (err) {
      showToast(err.message, 'error');
    } finally {
      submitBtn.disabled = false;
    }
  });

  // Transaction modal
  function syncTxModalFields() {
    const isDepot = el.txSource.value === 'DEPOT';
    el.txDepotFields.hidden = !isDepot;
    el.txGrossAmount.readOnly = isDepot;
    if (isDepot) {
      const qty = Math.max(0, parseInt(el.txGallonQty.value || '0', 10));
      const price = Math.max(0, parseInt(el.txPricePerGallon.value || String(PRICE_PER_GALLON), 10));
      el.txGrossAmount.value = String(qty * price);
    }
    const gross = Math.max(0, parseInt(el.txGrossAmount.value || '0', 10));
    const expense = Math.max(0, parseInt(el.txExpenseAmount.value || '0', 10));
    const net = gross - expense;
    el.txModalNetPreview.textContent = formatRp(net);
    el.txModalNetPreview.className = net < 0 ? 'text-danger' : 'text-success';
  }
  el.txSource.addEventListener('change', () => {
    if (el.txSource.value === 'ORTU' && !el.txId.value) {
      el.txGrossAmount.value = String(ORTU_DEFAULT_AMOUNT);
    }
    syncTxModalFields();
  });
  [el.txGallonQty, el.txPricePerGallon, el.txGrossAmount, el.txExpenseAmount].forEach((i) => i.addEventListener('input', syncTxModalFields));

  el.btnOpenTxModal.addEventListener('click', () => {
    el.txId.value = '';
    el.txModalTitle.textContent = 'Tambah Transaksi';
    el.txDate.value = el.quickDate.value || CONFIG.today;
    el.txSource.value = 'ORTU';
    el.txGallonQty.value = '0';
    el.txPricePerGallon.value = String(PRICE_PER_GALLON);
    el.txGrossAmount.value = String(ORTU_DEFAULT_AMOUNT);
    el.txExpenseAmount.value = '0';
    el.txNote.value = '';
    syncTxModalFields();
    openModal(el.txModal);
  });

  function openEditTxModal(tx) {
    el.txId.value = String(tx.id);
    el.txModalTitle.textContent = 'Edit Transaksi';
    el.txDate.value = tx.date;
    el.txSource.value = tx.source;
    el.txGallonQty.value = String(tx.gallon_qty || 0);
    el.txPricePerGallon.value = String(tx.price_per_gallon || PRICE_PER_GALLON);
    el.txGrossAmount.value = String(tx.gross_amount || 0);
    el.txExpenseAmount.value = String(tx.expense_amount || 0);
    el.txNote.value = tx.note || '';
    syncTxModalFields();
    openModal(el.txModal);
  }

  el.txForm.addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const isEdit = Boolean(el.txId.value);
    const submitBtn = document.getElementById('tx-submit-btn');
    submitBtn.disabled = true;
    try {
      await apiFetch(CONFIG.endpoints.transactions, {
        method: isEdit ? 'PUT' : 'POST',
        body: JSON.stringify({
          id: isEdit ? Number(el.txId.value) : undefined,
          date: el.txDate.value,
          source: el.txSource.value,
          gallon_qty: parseInt(el.txGallonQty.value || '0', 10),
          price_per_gallon: parseInt(el.txPricePerGallon.value || String(PRICE_PER_GALLON), 10),
          gross_amount: parseInt(el.txGrossAmount.value || '0', 10),
          expense_amount: parseInt(el.txExpenseAmount.value || '0', 10),
          note: el.txNote.value.trim(),
        }),
      });
      closeModal(el.txModal);
      showToast(isEdit ? 'Transaksi diperbarui.' : 'Transaksi ditambahkan.');
      await refreshAll();
    } catch (err) {
      showToast(err.message, 'error');
    } finally {
      submitBtn.disabled = false;
    }
  });

  // Multi-Kantong (Targets & Mutations)
  function openNewTargetModal() {
    el.targetId.value = '';
    el.targetModalTitle.textContent = 'Tambah Kantong Tabungan';
    el.targetTitle.value = '';
    el.targetCategory.value = 'Dana Darurat';
    el.targetAmount.value = '';
    el.targetDeadline.value = '';
    openModal(el.targetModal);
  }

  function openEditTargetModal(t) {
    el.targetId.value = String(t.id);
    el.targetModalTitle.textContent = 'Edit Kantong Tabungan';
    el.targetTitle.value = t.title;
    el.targetCategory.value = t.category || 'Umum';
    el.targetAmount.value = String(t.target_amount);
    el.targetDeadline.value = t.deadline || '';
    openModal(el.targetModal);
  }

  el.btnOpenTargetModal.addEventListener('click', openNewTargetModal);

  el.targetForm.addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const isEdit = Boolean(el.targetId.value);
    const submitBtn = document.getElementById('target-submit-btn');
    submitBtn.disabled = true;
    try {
      await apiFetch(CONFIG.endpoints.targets, {
        method: isEdit ? 'PUT' : 'POST',
        body: JSON.stringify({
          id: isEdit ? Number(el.targetId.value) : undefined,
          title: el.targetTitle.value.trim(),
          category: el.targetCategory.value,
          target_amount: parseInt(el.targetAmount.value || '0', 10),
          deadline: el.targetDeadline.value,
        }),
      });
      closeModal(el.targetModal);
      showToast(isEdit ? 'Kantong diperbarui.' : 'Kantong baru ditambahkan.');
      await refreshAll();
    } catch (err) {
      showToast(err.message, 'error');
    } finally {
      submitBtn.disabled = false;
    }
  });

  function openPocketMutModal(action, target) {
    el.pmAction.value = action;
    el.pmTargetId.value = String(target.id);
    el.pmDate.value = CONFIG.today;
    el.pmAmount.value = '';
    el.pmReason.value = '';
    el.pmPin.value = '';
    el.pmNote.value = '';

    const isDeposit = action === 'deposit';
    el.pmModalTitle.textContent = isDeposit ? `Setor ke "${target.title}"` : `Tarik dari "${target.title}"`;
    el.pmPocketInfo.textContent = `Saldo kantong saat ini: ${formatRp(target.current_balance)}`;
    el.pmReasonLabel.textContent = isDeposit ? 'Kategori Sumber Dana' : 'Alasan Penarikan';
    el.pmReason.placeholder = isDeposit ? 'Misal: Gaji, Depot Galon, Bonus' : 'Misal: Kebutuhan mendesak, bayar kuliah';
    el.pmPinGroup.hidden = isDeposit || !target.has_pin;
    el.pmPin.required = !isDeposit && Boolean(target.has_pin);
    openModal(el.pocketMutModal);
  }

  el.pocketMutForm.addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const submitBtn = document.getElementById('pm-submit-btn');
    submitBtn.disabled = true;
    try {
      const res = await apiFetch(CONFIG.endpoints.pockets, {
        method: 'POST',
        body: JSON.stringify({
          action: el.pmAction.value,
          target_id: Number(el.pmTargetId.value),
          date: el.pmDate.value,
          amount: parseInt(el.pmAmount.value || '0', 10),
          source_or_reason: el.pmReason.value.trim(),
          pin: el.pmPin.value.trim(),
          note: el.pmNote.value.trim(),
        }),
      });
      closeModal(el.pocketMutModal);
      showToast(res.message || 'Mutasi berhasil.');
      await refreshAll();
    } catch (err) {
      showToast(err.message, 'error');
    } finally {
      submitBtn.disabled = false;
    }
  });

  function syncTransferPinVisibility() {
    const fromId = Number(el.trFrom.value || 0);
    const fromPocket = state.targets.find((t) => t.id === fromId);
    const needPin = Boolean(fromPocket && fromPocket.is_locked && fromPocket.has_pin);
    el.trPinGroup.hidden = !needPin;
    el.trPin.required = needPin;
  }

  el.trFrom.addEventListener('change', syncTransferPinVisibility);

  el.btnOpenTransferModal.addEventListener('click', () => {
    if (state.targets.length < 2) {
      showToast('Buat minimal 2 kantong tabungan untuk melakukan transfer.', 'error');
      return;
    }
    el.trFrom.innerHTML = '';
    el.trTo.innerHTML = '';
    state.targets.forEach((t, idx) => {
      const opt1 = document.createElement('option');
      opt1.value = String(t.id);
      opt1.textContent = `${t.title} (${formatRp(t.current_balance)})`;
      el.trFrom.appendChild(opt1);

      const opt2 = document.createElement('option');
      opt2.value = String(t.id);
      opt2.textContent = `${t.title} (${formatRp(t.current_balance)})`;
      if (idx === 1) opt2.selected = true;
      el.trTo.appendChild(opt2);
    });
    el.trDate.value = CONFIG.today;
    el.trAmount.value = '';
    el.trReason.value = '';
    el.trPin.value = '';
    syncTransferPinVisibility();
    openModal(el.transferModal);
  });

  el.transferForm.addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const submitBtn = document.getElementById('tr-submit-btn');
    submitBtn.disabled = true;
    try {
      const res = await apiFetch(CONFIG.endpoints.pockets, {
        method: 'POST',
        body: JSON.stringify({
          action: 'transfer',
          from_target_id: Number(el.trFrom.value),
          to_target_id: Number(el.trTo.value),
          date: el.trDate.value,
          amount: parseInt(el.trAmount.value || '0', 10),
          source_or_reason: el.trReason.value.trim(),
          pin: el.trPin.value.trim(),
        }),
      });
      closeModal(el.transferModal);
      showToast(res.message || 'Transfer berhasil.');
      await refreshAll();
    } catch (err) {
      showToast(err.message, 'error');
    } finally {
      submitBtn.disabled = false;
    }
  });

  function openLockModal(t) {
    const isUnlock = Boolean(t.is_locked);
    el.lockTargetId.value = String(t.id);
    el.lockAction.value = isUnlock ? 'unlock' : 'lock';
    el.lockModalTitle.textContent = isUnlock ? `Buka Kunci "${t.title}"` : `Kunci Kantong "${t.title}"`;
    el.lockPin.value = '';
    el.lockUnlockDate.value = t.unlock_date || '';
    el.lockDateGroup.hidden = isUnlock;
    el.lockPinLabel.textContent = isUnlock ? 'Masukkan PIN Konfirmasi (jika diatur)' : 'PIN Konfirmasi (4–6 digit, opsional bila isi jatuh tempo)';
    el.lockInfo.textContent = isUnlock
      ? (t.unlock_date ? `Jatuh tempo saat ini: ${formatDateId(t.unlock_date)}` : 'Masukkan PIN untuk membuka kunci kantong.')
      : 'Dana tidak dapat ditarik/ditransfer selama kantong terkunci.';
    openModal(el.lockModal);
  }

  el.lockForm.addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const submitBtn = document.getElementById('lock-submit-btn');
    submitBtn.disabled = true;
    try {
      const res = await apiFetch(CONFIG.endpoints.targets, {
        method: 'POST',
        body: JSON.stringify({
          action: el.lockAction.value,
          id: Number(el.lockTargetId.value),
          pin: el.lockPin.value.trim(),
          unlock_date: el.lockUnlockDate.value,
        }),
      });
      closeModal(el.lockModal);
      showToast(res.message || 'Status kunci diperbarui.');
      await refreshAll();
    } catch (err) {
      showToast(err.message, 'error');
    } finally {
      submitBtn.disabled = false;
    }
  });

  // Renderers
  function renderProjectionTargetEta() {
    const primaryTarget = state.targets[0] || null;
    const remaining = primaryTarget
      ? Math.max(0, primaryTarget.target_amount - primaryTarget.current_balance)
      : null;

    document.querySelectorAll('.proj-eta').forEach((cell) => {
      if (!primaryTarget) {
        cell.textContent = 'Belum ada target';
        return;
      }
      if (remaining === 0) {
        cell.textContent = 'Target tercapai!';
        return;
      }
      const monthly = cell.getAttribute('data-proj-monthly');
      if (monthly) {
        cell.textContent = `± ${(Math.ceil((remaining / Number(monthly)) * 10) / 10).toLocaleString('id-ID')} bulan`;
        return;
      }
      const minM = Number(cell.getAttribute('data-proj-min') || 0);
      const maxM = Number(cell.getAttribute('data-proj-max') || 0);
      if (minM > 0 && maxM > 0) {
        const fastM = Math.ceil((remaining / maxM) * 10) / 10;
        const slowM = Math.ceil((remaining / minM) * 10) / 10;
        cell.textContent = `± ${fastM.toLocaleString('id-ID')} – ${slowM.toLocaleString('id-ID')} bulan`;
      }
    });
  }

  function renderTargets(targets, totalPocketBalance) {
    state.targets = targets;
    el.kpiPocketTotal.textContent = formatRp(totalPocketBalance);
    el.kpiPocketCount.textContent = `${targets.length} kantong aktif`;
    el.targetsContainer.innerHTML = '';

    renderPocketDoughnutChart(targets);

    if (!targets.length) {
      const empty = document.createElement('div');
      empty.className = 'empty-state';
      empty.textContent = 'Belum ada kantong tabungan. Klik "+ Kantong" untuk memulai Sinking Funds.';
      el.targetsContainer.appendChild(empty);
      renderProjectionTargetEta();
      return;
    }

    targets.forEach((t) => {
      const card = document.createElement('div');
      card.className = 'target-item';

      const top = document.createElement('div');
      top.className = 'target-item-top';

      const info = document.createElement('div');
      const title = document.createElement('h3');
      title.className = 'target-title';
      title.textContent = t.title;

      const metaRow = document.createElement('div');
      metaRow.className = 'target-meta-row';

      const catBadge = document.createElement('span');
      catBadge.className = 'badge badge-category';
      catBadge.textContent = t.category || 'Umum';
      metaRow.appendChild(catBadge);

      if (t.is_locked) {
        const lockBadge = document.createElement('span');
        lockBadge.className = 'badge badge-lock';
        lockBadge.textContent = t.unlock_date
          ? `Terkunci s/d ${formatDateId(t.unlock_date)}`
          : 'Terkunci (PIN)';
        metaRow.appendChild(lockBadge);
      }

      const meta = document.createElement('span');
      meta.className = 'target-meta';
      meta.textContent = t.deadline ? `Deadline: ${formatDateId(t.deadline)}` : 'Tanpa deadline';
      metaRow.appendChild(meta);

      info.append(title, metaRow);
      top.appendChild(info);

      const pct = Math.max(0, Math.min(100, Number(t.progress_pct || 0)));
      const track = document.createElement('div');
      track.className = 'progress-track';
      const fill = document.createElement('div');
      fill.className = 'progress-fill';
      fill.style.width = `${pct.toFixed(1)}%`;
      track.appendChild(fill);

      const numbers = document.createElement('div');
      numbers.className = 'target-numbers';
      const left = document.createElement('span');
      left.textContent = `${formatRp(t.current_balance)} / ${formatRp(t.target_amount)} (${pct.toFixed(1)}%)`;

      const right = document.createElement('strong');
      right.className = pct >= 100 ? 'text-success' : 'muted';
      if (pct >= 100) {
        right.textContent = 'Tercapai!';
      } else if (t.estimated_months) {
        right.textContent = `Est. ${Number(t.estimated_months).toLocaleString('id-ID')} bln lagi`;
      } else {
        right.textContent = `Kurang ${formatRp(Math.max(0, t.target_amount - t.current_balance))}`;
      }
      numbers.append(left, right);

      const actionBar = document.createElement('div');
      actionBar.className = 'target-action-bar';

      const depBtn = document.createElement('button');
      depBtn.type = 'button';
      depBtn.className = 'btn btn-success btn-sm';
      depBtn.textContent = 'Setor';
      depBtn.addEventListener('click', () => openPocketMutModal('deposit', t));

      const wdBtn = document.createElement('button');
      wdBtn.type = 'button';
      wdBtn.className = 'btn btn-outline btn-sm';
      wdBtn.textContent = 'Tarik';
      wdBtn.addEventListener('click', () => openPocketMutModal('withdraw', t));

      const lockBtn = document.createElement('button');
      lockBtn.type = 'button';
      lockBtn.className = 'btn btn-outline btn-sm';
      lockBtn.textContent = t.is_locked ? 'Buka Kunci' : 'Kunci';
      lockBtn.addEventListener('click', () => openLockModal(t));

      const editBtn = document.createElement('button');
      editBtn.type = 'button';
      editBtn.className = 'btn btn-outline btn-sm';
      editBtn.textContent = 'Edit';
      editBtn.addEventListener('click', () => openEditTargetModal(t));

      const delBtn = document.createElement('button');
      delBtn.type = 'button';
      delBtn.className = 'btn btn-danger btn-sm';
      delBtn.textContent = 'Hapus';
      delBtn.addEventListener('click', async () => {
        if (!window.confirm(`Hapus kantong "${t.title}"?`)) return;
        try {
          await apiFetch(`${CONFIG.endpoints.targets}?id=${encodeURIComponent(t.id)}`, { method: 'DELETE' });
          showToast('Kantong dihapus.');
          await refreshAll();
        } catch (err) {
          showToast(err.message, 'error');
        }
      });

      actionBar.append(depBtn, wdBtn, lockBtn, editBtn, delBtn);
      card.append(top, track, numbers, actionBar);
      el.targetsContainer.appendChild(card);
    });

    renderProjectionTargetEta();
  }

  function renderMutations(rows) {
    el.mutationsTbody.innerHTML = '';
    if (!rows.length) {
      const tr = document.createElement('tr');
      const td = document.createElement('td');
      td.colSpan = 5;
      td.className = 'text-center muted';
      td.textContent = 'Belum ada mutasi kantong.';
      tr.appendChild(td);
      el.mutationsTbody.appendChild(tr);
      return;
    }

    rows.slice(0, 15).forEach((m) => {
      const tr = document.createElement('tr');
      const tdDate = document.createElement('td');
      tdDate.textContent = formatDateId(m.date);
      const tdTitle = document.createElement('td');
      tdTitle.textContent = m.target_title;
      const tdType = document.createElement('td');
      const badge = document.createElement('span');
      badge.className = `badge badge-${String(m.type).toLowerCase()}`;
      badge.textContent = m.type;
      tdType.appendChild(badge);
      const tdAmt = document.createElement('td');
      tdAmt.className = `text-right ${m.type === 'DEPOSIT' || m.type === 'TRANSFER_IN' ? 'text-success' : 'text-danger'}`;
      tdAmt.textContent = `${m.type === 'DEPOSIT' || m.type === 'TRANSFER_IN' ? '+' : '-'}${formatRp(m.amount)}`;
      const tdReason = document.createElement('td');
      tdReason.textContent = m.source_or_reason;
      tr.append(tdDate, tdTitle, tdType, tdAmt, tdReason);
      el.mutationsTbody.appendChild(tr);
    });
  }

  // Gold Module
  function updateGoldPreview() {
    const gr = Math.max(0, parseFloat(el.goldGrams.value || '0'));
    const pr = Math.max(0, parseFloat(el.goldPrice.value || '0'));
    el.goldTotalPreview.textContent = formatRp(gr * pr);
  }
  el.goldGrams.addEventListener('input', updateGoldPreview);
  el.goldPrice.addEventListener('input', updateGoldPreview);

  el.btnOpenGoldModal.addEventListener('click', () => {
    el.goldDate.value = CONFIG.today;
    el.goldType.value = 'BUY';
    el.goldGrams.value = '';
    el.goldPrice.value = el.goldBuybackInput.value || '1400000';
    el.goldPlatform.value = '';
    el.goldNote.value = '';
    updateGoldPreview();
    openModal(el.goldModal);
  });

  el.goldForm.addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const submitBtn = document.getElementById('gold-submit-btn');
    submitBtn.disabled = true;
    try {
      const res = await apiFetch(CONFIG.endpoints.gold, {
        method: 'POST',
        body: JSON.stringify({
          date: el.goldDate.value,
          type: el.goldType.value,
          grams: parseFloat(el.goldGrams.value || '0'),
          price_per_gram: parseInt(el.goldPrice.value || '0', 10),
          platform: el.goldPlatform.value.trim(),
          note: el.goldNote.value.trim(),
        }),
      });
      closeModal(el.goldModal);
      showToast(res.message || 'Transaksi emas tersimpan.');
      await Promise.all([loadGold(), loadAuditLogs()]);
    } catch (err) {
      showToast(err.message, 'error');
    } finally {
      submitBtn.disabled = false;
    }
  });

  el.buybackForm.addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const btn = document.getElementById('btn-save-buyback');
    btn.disabled = true;
    try {
      await apiFetch(CONFIG.endpoints.gold, {
        method: 'PUT',
        body: JSON.stringify({
          buyback_price_per_gram: parseInt(el.goldBuybackInput.value || '0', 10),
        }),
      });
      showToast('Harga buyback emas diperbarui.');
      await Promise.all([loadGold(), loadAuditLogs()]);
    } catch (err) {
      showToast(err.message, 'error');
    } finally {
      btn.disabled = false;
    }
  });

  function renderGold(summary, rows) {
    state.goldSummary = summary;
    el.goldTotalGrams.textContent = `${summary.total_grams} gram`;
    el.goldAvgBuy.textContent = formatRp(summary.avg_buy_price);
    el.goldCurrentValue.textContent = formatRp(summary.current_asset_value);
    el.goldBuybackInput.value = String(summary.buyback_price_per_gram || 1400000);

    const pl = Number(summary.profit_loss || 0);
    el.goldProfitLoss.textContent = `${pl >= 0 ? '+' : ''}${formatRp(pl)} (${summary.profit_loss_pct}%)`;
    el.goldProfitLoss.className = pl < 0 ? 'text-danger' : 'text-success';

    el.kpiGoldValue.textContent = formatRp(summary.current_asset_value);
    el.kpiGoldGrams.textContent = summary.total_grams;

    el.goldTbody.innerHTML = '';
    if (!rows.length) {
      const tr = document.createElement('tr');
      const td = document.createElement('td');
      td.colSpan = 8;
      td.className = 'text-center muted';
      td.textContent = 'Belum ada transaksi emas.';
      tr.appendChild(td);
      el.goldTbody.appendChild(tr);
      return;
    }

    rows.forEach((g) => {
      const tr = document.createElement('tr');
      const tdDate = document.createElement('td');
      tdDate.textContent = formatDateId(g.date);
      const tdType = document.createElement('td');
      const badge = document.createElement('span');
      badge.className = `badge ${g.type === 'BUY' ? 'badge-gold' : 'badge-withdraw'}`;
      badge.textContent = g.type === 'BUY' ? 'BELI' : 'JUAL';
      tdType.appendChild(badge);
      const tdGr = document.createElement('td');
      tdGr.className = 'text-right';
      tdGr.textContent = `${g.grams} gr`;
      const tdPr = document.createElement('td');
      tdPr.className = 'text-right';
      tdPr.textContent = formatRp(g.price_per_gram);
      const tdTot = document.createElement('td');
      tdTot.className = 'text-right';
      tdTot.textContent = formatRp(g.total_amount);
      const tdPlat = document.createElement('td');
      tdPlat.textContent = g.platform || '-';
      const tdNote = document.createElement('td');
      tdNote.textContent = g.note || '-';
      const tdAct = document.createElement('td');
      tdAct.className = 'text-center';
      const delBtn = document.createElement('button');
      delBtn.type = 'button';
      delBtn.className = 'btn btn-danger btn-sm';
      delBtn.textContent = 'Hapus';
      delBtn.addEventListener('click', async () => {
        if (!window.confirm('Hapus catatan transaksi emas ini?')) return;
        try {
          await apiFetch(`${CONFIG.endpoints.gold}?id=${encodeURIComponent(g.id)}`, { method: 'DELETE' });
          showToast('Transaksi emas dihapus.');
          await Promise.all([loadGold(), loadAuditLogs()]);
        } catch (err) {
          showToast(err.message, 'error');
        }
      });
      tdAct.appendChild(delBtn);

      tr.append(tdDate, tdType, tdGr, tdPr, tdTot, tdPlat, tdNote, tdAct);
      el.goldTbody.appendChild(tr);
    });
  }

  // Transactions Table & Filters
  function renderTransactionsTable(rows, summary) {
    el.txTbody.innerHTML = '';
    if (!rows.length) {
      const tr = document.createElement('tr');
      const td = document.createElement('td');
      td.colSpan = 8;
      td.className = 'text-center muted';
      td.textContent = 'Belum ada transaksi pada filter ini.';
      tr.appendChild(td);
      el.txTbody.appendChild(tr);
    } else {
      rows.forEach((tx) => {
        const tr = document.createElement('tr');
        const tdDate = document.createElement('td');
        tdDate.textContent = formatDateId(tx.date);
        const timeStr = formatTimeFromTimestamp(tx.created_at);
        if (timeStr) {
          const timeSub = document.createElement('span');
          timeSub.className = 'tx-time-sub';
          timeSub.textContent = `Pukul ${timeStr}`;
          tdDate.appendChild(timeSub);
        }

        const tdSource = document.createElement('td');
        const badge = document.createElement('span');
        badge.className = `badge badge-${String(tx.source).toLowerCase()}`;
        badge.textContent = formatSourceLabel(tx.source);
        tdSource.appendChild(badge);

        const tdGallon = document.createElement('td');
        tdGallon.className = 'text-right';
        tdGallon.textContent = tx.source === 'DEPOT' ? String(tx.gallon_qty) : '-';

        const tdGross = document.createElement('td');
        tdGross.className = 'text-right';
        tdGross.textContent = formatRp(tx.gross_amount);

        const tdExpense = document.createElement('td');
        tdExpense.className = 'text-right text-danger';
        tdExpense.textContent = formatRp(tx.expense_amount);

        const tdNet = document.createElement('td');
        tdNet.className = `text-right ${tx.net_saved < 0 ? 'text-danger' : 'text-success'}`;
        const strong = document.createElement('strong');
        strong.textContent = formatRp(tx.net_saved);
        tdNet.appendChild(strong);

        const tdNote = document.createElement('td');
        tdNote.textContent = tx.note || '-';

        const tdAction = document.createElement('td');
        tdAction.className = 'text-center';
        const wrap = document.createElement('div');
        wrap.className = 'action-btns';
        const editBtn = document.createElement('button');
        editBtn.type = 'button';
        editBtn.className = 'btn btn-outline btn-sm';
        editBtn.textContent = 'Edit';
        editBtn.addEventListener('click', () => openEditTxModal(tx));
        const delBtn = document.createElement('button');
        delBtn.type = 'button';
        delBtn.className = 'btn btn-danger btn-sm';
        delBtn.textContent = 'Hapus';
        delBtn.addEventListener('click', async () => {
          if (!window.confirm('Hapus transaksi ini?')) return;
          try {
            await apiFetch(`${CONFIG.endpoints.transactions}?id=${encodeURIComponent(tx.id)}`, { method: 'DELETE' });
            showToast('Transaksi dihapus.');
            await refreshAll();
          } catch (err) {
            showToast(err.message, 'error');
          }
        });
        wrap.append(editBtn, delBtn);
        tdAction.appendChild(wrap);

        tr.append(tdDate, tdSource, tdGallon, tdGross, tdExpense, tdNet, tdNote, tdAction);
        el.txTbody.appendChild(tr);
      });
    }

    el.filteredCount.textContent = String(summary.count || 0);
    el.filteredGallons.textContent = String(summary.total_gallons || 0);
    el.filteredGross.textContent = formatRp(summary.total_gross || 0);
    el.filteredExpense.textContent = formatRp(summary.total_expense || 0);
    el.filteredNet.textContent = formatRp(summary.total_net || 0);
    el.filteredNet.className = (summary.total_net || 0) < 0 ? 'text-danger' : 'text-success';
  }

  function renderMonthDropdown(availableMonths) {
    const prevValue = state.monthOptionsInitialized ? el.filterMonth.value : state.filterMonth;
    el.filterMonth.innerHTML = '';
    const allOpt = document.createElement('option');
    allOpt.value = '';
    allOpt.textContent = 'Semua Bulan';
    el.filterMonth.appendChild(allOpt);
    availableMonths.forEach((ym) => {
      const opt = document.createElement('option');
      opt.value = ym;
      opt.textContent = formatMonthId(ym);
      el.filterMonth.appendChild(opt);
    });
    el.filterMonth.value = prevValue && availableMonths.includes(prevValue) ? prevValue : '';
    state.filterMonth = el.filterMonth.value;
    state.monthOptionsInitialized = true;
    updateExportLinks();
  }

  function updateExportLinks() {
    const txParams = new URLSearchParams();
    if (state.filterStartDate) txParams.set('start_date', state.filterStartDate);
    if (state.filterEndDate) txParams.set('end_date', state.filterEndDate);
    if (!state.filterStartDate && !state.filterEndDate && state.filterMonth) {
      txParams.set('month', state.filterMonth);
    }
    if (state.filterSource) txParams.set('source', state.filterSource);
    const qs = txParams.toString();
    el.btnExportCsv.href = qs ? `${CONFIG.endpoints.exportCsv}?${qs}` : CONFIG.endpoints.exportCsv;

    const mutParams = new URLSearchParams({ type: 'mutations' });
    if (state.filterStartDate) mutParams.set('start_date', state.filterStartDate);
    if (state.filterEndDate) mutParams.set('end_date', state.filterEndDate);
    el.btnExportMutCsv.href = `${CONFIG.endpoints.exportCsv}?${mutParams.toString()}`;

    const goldParams = new URLSearchParams({ type: 'gold' });
    if (state.filterStartDate) goldParams.set('start_date', state.filterStartDate);
    if (state.filterEndDate) goldParams.set('end_date', state.filterEndDate);
    el.btnExportGoldCsv.href = `${CONFIG.endpoints.exportCsv}?${goldParams.toString()}`;
  }

  function renderAuditLogs(logs) {
    el.auditTbody.innerHTML = '';
    if (!logs.length) {
      const tr = document.createElement('tr');
      const td = document.createElement('td');
      td.colSpan = 5;
      td.className = 'text-center muted';
      td.textContent = 'Belum ada log aktivitas.';
      tr.appendChild(td);
      el.auditTbody.appendChild(tr);
      return;
    }

    logs.forEach((log) => {
      const tr = document.createElement('tr');
      const tdTime = document.createElement('td');
      tdTime.textContent = log.created_at || '-';
      const tdAct = document.createElement('td');
      const badge = document.createElement('span');
      badge.className = 'badge badge-lainnya';
      badge.textContent = log.action;
      tdAct.appendChild(badge);
      const tdEnt = document.createElement('td');
      tdEnt.textContent = log.entity_type;
      const tdDesc = document.createElement('td');
      tdDesc.className = 'audit-desc';
      tdDesc.textContent = log.description;
      const tdIp = document.createElement('td');
      tdIp.className = 'muted';
      tdIp.textContent = log.ip_address || '-';
      tr.append(tdTime, tdAct, tdEnt, tdDesc, tdIp);
      el.auditTbody.appendChild(tr);
    });
  }

  // Smoke-Free Module
  function formatDurationCompact(totalSeconds) {
    const sec = Math.max(0, Math.floor(totalSeconds));
    return `${Math.floor(sec / 86400)} hari ${Math.floor((sec % 86400) / 3600)} jam ${Math.floor((sec % 3600) / 60)} mnt`;
  }

  function getLiveSmokeMetrics() {
    const p = state.smokeProfile;
    if (!p) return null;
    const extraSec = state.smokeFetchedAtMs > 0 ? Math.max(0, Math.floor((Date.now() - state.smokeFetchedAtMs) / 1000)) : 0;
    const elapsedSec = Math.max(0, Number(p.elapsed_seconds || 0) + extraSec);
    const dailyCost = (Number(p.cigarettes_per_day || 0) / Math.max(1, Number(p.cigarettes_per_pack || 12))) * Number(p.pack_price || 0);
    const streakSaved = Math.floor((elapsedSec / 86400) * dailyCost);
    const totalSaved = Number(p.previous_saved_total || 0) + streakSaved;
    const claimable = Math.max(0, totalSaved - Number(p.total_claimed_amount || 0));
    const cigsAvoided = Math.floor((elapsedSec / 86400) * Number(p.cigarettes_per_day || 0));
    return { elapsedSec, dailyCost: Math.round(dailyCost), streakSaved, totalSaved, claimable, cigsAvoided, longestSec: Math.max(elapsedSec, Number(p.longest_streak_seconds || 0)) };
  }

  function renderSmokeFreeUI() {
    const p = state.smokeProfile;
    if (!p) {
      el.smokeEmptyState.hidden = false;
      el.smokeActiveState.hidden = true;
      el.smokeHeaderActions.hidden = true;
      return;
    }
    el.smokeEmptyState.hidden = true;
    el.smokeActiveState.hidden = false;
    el.smokeHeaderActions.hidden = false;

    const m = getLiveSmokeMetrics();
    const d = Math.floor(m.elapsedSec / 86400);
    const h = String(Math.floor((m.elapsedSec % 86400) / 3600)).padStart(2, '0');
    const mn = String(Math.floor((m.elapsedSec % 3600) / 60)).padStart(2, '0');
    const s = String(m.elapsedSec % 60).padStart(2, '0');

    el.smokeTimerText.textContent = `${d} hari : ${h} jam : ${mn} mnt : ${s} dtk`;
    el.smokeMotivationText.textContent = p.motivation_note ? `"${p.motivation_note}"` : 'Setiap jam tanpa rokok adalah kemenangan untuk tubuh dan tabungan Anda.';
    el.smokeClaimable.textContent = formatRp(m.claimable);
    el.btnSmokeClaim.disabled = m.claimable < 100;
    el.smokeCigsAvoided.textContent = `${rupiahFmt.format(m.cigsAvoided)} batang`;
    el.smokeMoneySaved.textContent = formatRp(m.totalSaved);
    el.smokeDailyCost.textContent = `${formatRp(m.dailyCost)} / hari`;
    el.smokeLongestStreak.textContent = formatDurationCompact(m.longestSec);

    const next = SMOKE_MILESTONES.find((ms) => m.elapsedSec < ms.sec) || null;
    if (next) {
      const pct = Math.min(100, (m.elapsedSec / next.sec) * 100);
      el.smokeNextMilestoneTitle.textContent = `Target Berikutnya (${next.label}): ${next.desc}`;
      el.smokeNextMilestonePct.textContent = `${pct.toFixed(1)}%`;
      el.smokeMilestoneBar.style.width = `${pct.toFixed(1)}%`;
    } else {
      el.smokeNextMilestoneTitle.textContent = 'Luar biasa! Seluruh target kesehatan utama tercapai!';
      el.smokeNextMilestonePct.textContent = '100%';
      el.smokeMilestoneBar.style.width = '100%';
    }

    el.smokeMilestonesList.innerHTML = '';
    SMOKE_MILESTONES.forEach((ms) => {
      const unlocked = m.elapsedSec >= ms.sec;
      const b = document.createElement('span');
      b.className = `smoke-badge-item${unlocked ? ' unlocked' : ''}`;
      b.title = ms.desc;
      b.textContent = `${unlocked ? '✓ ' : ''}${ms.label}`;
      el.smokeMilestonesList.appendChild(b);
    });
  }

  function openSmokeModal() {
    const p = state.smokeProfile;
    el.smokeQuitAt.value = p && p.quit_started_at ? p.quit_started_at.slice(0, 16).replace(' ', 'T') : '';
    el.smokePerDay.value = String(p ? p.cigarettes_per_day : 12);
    el.smokePerPack.value = String(p ? p.cigarettes_per_pack : 12);
    el.smokePackPrice.value = String(p ? p.pack_price : 25000);
    el.smokeMotivation.value = p ? (p.motivation_note || '') : '';
    openModal(el.smokeModal);
  }
  el.btnSmokeStart.addEventListener('click', openSmokeModal);
  el.btnSmokeEdit.addEventListener('click', openSmokeModal);

  el.smokeForm.addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const btn = document.getElementById('smoke-submit-btn');
    btn.disabled = true;
    try {
      const res = await apiFetch(CONFIG.endpoints.smokeFree, {
        method: 'PUT',
        body: JSON.stringify({
          quit_started_at: el.smokeQuitAt.value || '',
          cigarettes_per_day: parseInt(el.smokePerDay.value || '12', 10),
          cigarettes_per_pack: parseInt(el.smokePerPack.value || '12', 10),
          pack_price: parseInt(el.smokePackPrice.value || '25000', 10),
          motivation_note: el.smokeMotivation.value.trim(),
        }),
      });
      state.smokeProfile = res.profile || null;
      state.smokeFetchedAtMs = Date.now();
      renderSmokeFreeUI();
      closeModal(el.smokeModal);
      showToast('Pelacak berhenti merokok aktif!');
      await loadAuditLogs();
    } catch (err) {
      showToast(err.message, 'error');
    } finally {
      btn.disabled = false;
    }
  });

  el.btnSmokeClaim.addEventListener('click', async () => {
    el.btnSmokeClaim.disabled = true;
    try {
      const res = await apiFetch(CONFIG.endpoints.smokeFree, {
        method: 'POST',
        body: JSON.stringify({ action: 'claim' }),
      });
      state.smokeProfile = res.profile || null;
      state.smokeFetchedAtMs = Date.now();
      renderSmokeFreeUI();
      showToast(res.message || 'Berhasil diklaim!');
      await refreshAll();
    } catch (err) {
      showToast(err.message, 'error');
    } finally {
      renderSmokeFreeUI();
    }
  });

  el.btnSmokeRelapse.addEventListener('click', async () => {
    if (!window.confirm('Reset timer ke 0 sekarang? Rekor terlama & uang sebelumnya tetap aman tersimpan.')) return;
    try {
      const res = await apiFetch(CONFIG.endpoints.smokeFree, {
        method: 'POST',
        body: JSON.stringify({ action: 'relapse' }),
      });
      state.smokeProfile = res.profile || null;
      state.smokeFetchedAtMs = Date.now();
      renderSmokeFreeUI();
      showToast(res.message || 'Timer di-reset.');
      await loadAuditLogs();
    } catch (err) {
      showToast(err.message, 'error');
    }
  });

  function startCravingTimer() {
    if (state.cravingIntervalId) clearInterval(state.cravingIntervalId);
    state.cravingSecondsLeft = 180;
    const renderTick = () => {
      const s = state.cravingSecondsLeft;
      el.cravingCountdown.textContent = `${String(Math.floor(s / 60)).padStart(2, '0')}:${String(s % 60).padStart(2, '0')}`;
      if (s <= 0) {
        el.cravingBreathPhase.textContent = 'Selamat! Puncak keinginan sudah lewat!';
        clearInterval(state.cravingIntervalId);
        state.cravingIntervalId = null;
        return;
      }
      const pos = (180 - s) % 14;
      if (pos < 4) el.cravingBreathPhase.textContent = `Tarik napas pelan (${4 - pos} dtk)...`;
      else if (pos < 8) el.cravingBreathPhase.textContent = `Tahan napas (${8 - pos} dtk)...`;
      else el.cravingBreathPhase.textContent = `Hembuskan perlahan (${14 - pos} dtk)...`;
    };
    renderTick();
    state.cravingIntervalId = setInterval(() => {
      state.cravingSecondsLeft = Math.max(0, state.cravingSecondsLeft - 1);
      renderTick();
    }, 1000);
  }
  el.btnSmokeCraving.addEventListener('click', () => {
    const m = getLiveSmokeMetrics();
    el.cravingMotivationEcho.textContent = (state.smokeProfile && state.smokeProfile.motivation_note) || 'Tetap sehat & bebas rokok!';
    el.cravingStreakEcho.textContent = m ? formatDurationCompact(m.elapsedSec) : '0 hari';
    el.cravingSavedEcho.textContent = m ? formatRp(m.totalSaved) : 'Rp0';
    openModal(el.cravingModal);
    startCravingTimer();
  });
  el.btnCravingRestart.addEventListener('click', startCravingTimer);

  // Change Password Modal
  el.btnOpenPasswordModal.addEventListener('click', () => {
    el.passwordForm.reset();
    openModal(el.passwordModal);
  });
  el.passwordForm.addEventListener('submit', async (ev) => {
    ev.preventDefault();
    if (el.newPassword.value !== el.confirmNewPassword.value) {
      showToast('Konfirmasi password baru tidak cocok.', 'error');
      return;
    }
    const btn = document.getElementById('password-submit-btn');
    btn.disabled = true;
    try {
      const res = await apiFetch(CONFIG.endpoints.changePassword, {
        method: 'POST',
        body: JSON.stringify({
          current_password: el.currentPassword.value,
          new_password: el.newPassword.value,
          confirm_password: el.confirmNewPassword.value,
        }),
      });
      if (res.csrfToken) CONFIG.csrfToken = res.csrfToken;
      el.passwordForm.reset();
      closeModal(el.passwordModal);
      showToast('Password berhasil diperbarui.');
      await loadAuditLogs();
    } catch (err) {
      showToast(err.message, 'error');
    } finally {
      btn.disabled = false;
    }
  });

  // Data loaders
  async function loadTransactions() {
    const params = new URLSearchParams();
    if (state.filterStartDate) params.set('start_date', state.filterStartDate);
    if (state.filterEndDate) params.set('end_date', state.filterEndDate);
    if (!state.filterStartDate && !state.filterEndDate && state.filterMonth) {
      params.set('month', state.filterMonth);
    }
    if (state.filterSource) params.set('source', state.filterSource);

    const url = params.toString() ? `${CONFIG.endpoints.transactions}?${params.toString()}` : CONFIG.endpoints.transactions;
    const data = await apiFetch(url);
    state.transactions = data.transactions || [];
    state.totalNetAllTime = data.overall_summary?.total_net_all_time || 0;

    renderMonthDropdown(data.available_months || []);
    renderTransactionsTable(state.transactions, data.filtered_summary || {});
    renderGrowthLineChart(data.monthly_series || []);

    const o = data.overall_summary || {};
    el.kpiTotalNet.textContent = formatRp(o.total_net_all_time || 0);
    el.kpiMonthNet.textContent = formatRp(o.current_month_net || 0);
    el.kpiMonthLabel.textContent = formatMonthId(CONFIG.currentMonth);
  }

  async function loadTargets() {
    const data = await apiFetch(CONFIG.endpoints.targets);
    renderTargets(data.targets || [], data.total_pocket_balance || 0);
  }

  async function loadMutations() {
    try {
      const data = await apiFetch(CONFIG.endpoints.pockets);
      state.mutations = data.mutations || [];
      renderMutations(state.mutations);
    } catch {
      renderMutations([]);
    }
  }

  async function loadGold() {
    try {
      const data = await apiFetch(CONFIG.endpoints.gold);
      renderGold(data.summary, data.transactions || []);
    } catch {
      // Biarkan tampilan default bila tabel belum dimigrasi
    }
  }

  async function loadSmokeFree() {
    try {
      const data = await apiFetch(CONFIG.endpoints.smokeFree);
      state.smokeProfile = data.profile || null;
      state.smokeFetchedAtMs = Date.now();
      renderSmokeFreeUI();
    } catch {
      // Abaikan jika gagal sementara
    }
  }

  async function loadAuditLogs() {
    try {
      const data = await apiFetch(CONFIG.endpoints.auditLogs);
      renderAuditLogs(data.logs || []);
    } catch {
      // Abaikan jika tabel belum dimigrasi
    }
  }

  async function refreshAll() {
    await Promise.all([
      loadTransactions(),
      loadTargets(),
      loadMutations(),
      loadGold(),
      loadSmokeFree(),
      loadAuditLogs(),
    ]);
  }

  // Filter events
  el.filterMonth.addEventListener('change', async () => {
    state.filterMonth = el.filterMonth.value;
    state.filterStartDate = '';
    state.filterEndDate = '';
    el.filterStartDate.value = '';
    el.filterEndDate.value = '';
    updateExportLinks();
    await loadTransactions().catch((err) => showToast(err.message, 'error'));
  });
  el.filterSource.addEventListener('change', async () => {
    state.filterSource = el.filterSource.value;
    updateExportLinks();
    await loadTransactions().catch((err) => showToast(err.message, 'error'));
  });
  [el.filterStartDate, el.filterEndDate].forEach((input) => {
    input.addEventListener('change', async () => {
      state.filterStartDate = el.filterStartDate.value;
      state.filterEndDate = el.filterEndDate.value;
      updateExportLinks();
      await loadTransactions().catch((err) => showToast(err.message, 'error'));
    });
  });
  el.btnRefreshAudit.addEventListener('click', () => loadAuditLogs());

  // Init
  tickRealTimeClock();
  setInterval(() => {
    tickRealTimeClock();
    if (state.smokeProfile) renderSmokeFreeUI();
  }, 1000);
  updateQuickOrtuButton();
  updateQuickDepotPreview();
  updateExportLinks();
  refreshAll().catch((err) => showToast(err.message || 'Gagal memuat data awal.', 'error'));
})();
