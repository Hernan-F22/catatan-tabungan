(() => {
  'use strict';

  const CONFIG = {
    csrfToken: '',
    today: '',
    currentMonth: '',
    endpoints: {
      me: '/api/auth/me',
      logout: '/api/auth/logout',
      transactions: '/api/transactions',
      targets: '/api/targets',
      exportCsv: '/api/export_csv',
      changePassword: '/api/auth/change-password',
    },
  };

  const PRICE_PER_GALLON = 5000;
  const ORTU_DEFAULT_AMOUNT = 20000;

  const state = {
    transactions: [],
    targets: [],
    totalNetAllTime: 0,
    filterMonth: '',
    filterSource: '',
    monthOptionsInitialized: false,
    isCustomQuickDate: false,
  };

  // Elements
  const el = {
    currentUsername: document.getElementById('current-username'),
    btnLogout: document.getElementById('btn-logout'),
    toastContainer: document.getElementById('toast-container'),
    kpiTotalNet: document.getElementById('kpi-total-net'),
    kpiMonthNet: document.getElementById('kpi-month-net'),
    kpiMonthLabel: document.getElementById('kpi-month-label'),
    kpiMonthGross: document.getElementById('kpi-month-gross'),
    kpiMonthGallons: document.getElementById('kpi-month-gallons'),
    kpiMonthExpense: document.getElementById('kpi-month-expense'),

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

    targetsContainer: document.getElementById('targets-container'),
    btnOpenTargetModal: document.getElementById('btn-open-target-modal'),
    targetModal: document.getElementById('target-modal'),
    targetModalTitle: document.getElementById('target-modal-title'),
    targetForm: document.getElementById('target-form'),
    targetId: document.getElementById('target-id'),
    targetTitle: document.getElementById('target-title'),
    targetAmount: document.getElementById('target-amount'),
    targetDeadline: document.getElementById('target-deadline'),

    filterMonth: document.getElementById('filter-month'),
    filterSource: document.getElementById('filter-source'),
    btnExportCsv: document.getElementById('btn-export-csv'),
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

    btnOpenPasswordModal: document.getElementById('btn-open-password-modal'),
    passwordModal: document.getElementById('password-modal'),
    passwordForm: document.getElementById('password-form'),
    currentPassword: document.getElementById('current-password'),
    newPassword: document.getElementById('new-password'),
    confirmNewPassword: document.getElementById('confirm-new-password'),
  };

  // Formatters
  const rupiahFmt = new Intl.NumberFormat('id-ID');
  function formatRp(value) {
    const num = Number(value) || 0;
    const prefix = num < 0 ? '-Rp' : 'Rp';
    return prefix + rupiahFmt.format(Math.abs(num));
  }

  function formatDateId(ymd) {
    if (!ymd) return '-';
    const parts = ymd.split('-');
    if (parts.length !== 3) return ymd;
    const months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    const mIdx = parseInt(parts[1], 10) - 1;
    return `${parseInt(parts[2], 10)} ${months[mIdx] || parts[1]} ${parts[0]}`;
  }

  function formatMonthId(ym) {
    if (!ym) return 'Semua Bulan';
    const [y, m] = ym.split('-');
    const months = [
      'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
      'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
    ];
    const mIdx = parseInt(m, 10) - 1;
    return `${months[mIdx] || m} ${y}`;
  }

  function getLocalTodayYmd() {
    const now = new Date();
    const y = now.getFullYear();
    const m = String(now.getMonth() + 1).padStart(2, '0');
    const d = String(now.getDate()).padStart(2, '0');
    return `${y}-${m}-${d}`;
  }

  function formatTimeFromTimestamp(ts) {
    if (!ts || typeof ts !== 'string') return '';
    const match = ts.match(/\b(\d{2}:\d{2})(?::\d{2})?/);
    return match ? match[1] : '';
  }

  function tickRealTimeClock() {
    const now = new Date();
    const todayYmd = getLocalTodayYmd();
    CONFIG.today = todayYmd;
    CONFIG.currentMonth = todayYmd.slice(0, 7);

    if (el.realtimeClock) {
      const days = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];
      const months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
      const hh = String(now.getHours()).padStart(2, '0');
      const mm = String(now.getMinutes()).padStart(2, '0');
      const ss = String(now.getSeconds()).padStart(2, '0');
      el.realtimeClock.textContent =
        `${days[now.getDay()]}, ${now.getDate()} ${months[now.getMonth()]} ${now.getFullYear()} • ${hh}:${mm}:${ss}`;
    }

    if (!state.isCustomQuickDate && el.quickDate && el.quickDate.value !== todayYmd) {
      el.quickDate.value = todayYmd;
    }

    if (el.btnResetToday) {
      el.btnResetToday.hidden = !state.isCustomQuickDate;
    }
  }

  function showToast(message, type = 'success') {
    const toast = document.createElement('div');
    toast.className = `toast toast-${type}`;
    toast.textContent = message;
    el.toastContainer.appendChild(toast);
    setTimeout(() => {
      toast.remove();
    }, 3500);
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

    const res = await fetch(url, {
      credentials: 'same-origin',
      ...options,
      headers,
    });

    if (res.status === 401) {
      window.location.replace('/login');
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

  // Modal helpers
  function openModal(modalEl) {
    modalEl.hidden = false;
  }

  function closeModal(modalEl) {
    modalEl.hidden = true;
  }

  document.querySelectorAll('[data-close-modal]').forEach((trigger) => {
    trigger.addEventListener('click', () => {
      const targetId = trigger.getAttribute('data-close-modal');
      const modalEl = document.getElementById(targetId);
      if (modalEl) closeModal(modalEl);
    });
  });

  // Quick Depot preview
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

  function formatSourceLabel(source) {
    if (source === 'ORTU') return 'UANG HARIAN';
    return String(source || '');
  }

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

  // Quick Depot submit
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

  // Transaction modal logic
  function syncTxModalFields() {
    const source = el.txSource.value;
    const isDepot = source === 'DEPOT';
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
  [el.txGallonQty, el.txPricePerGallon, el.txGrossAmount, el.txExpenseAmount].forEach((input) => {
    input.addEventListener('input', syncTxModalFields);
  });

  function openNewTxModal() {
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
  }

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

  el.btnOpenTxModal.addEventListener('click', openNewTxModal);

  el.txForm.addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const id = el.txId.value;
    const isEdit = Boolean(id);
    const submitBtn = document.getElementById('tx-submit-btn');
    submitBtn.disabled = true;

    try {
      const payload = {
        id: isEdit ? Number(id) : undefined,
        date: el.txDate.value,
        source: el.txSource.value,
        gallon_qty: parseInt(el.txGallonQty.value || '0', 10),
        price_per_gallon: parseInt(el.txPricePerGallon.value || String(PRICE_PER_GALLON), 10),
        gross_amount: parseInt(el.txGrossAmount.value || '0', 10),
        expense_amount: parseInt(el.txExpenseAmount.value || '0', 10),
        note: el.txNote.value.trim(),
      };

      await apiFetch(CONFIG.endpoints.transactions, {
        method: isEdit ? 'PUT' : 'POST',
        body: JSON.stringify(payload),
      });

      closeModal(el.txModal);
      showToast(isEdit ? 'Transaksi berhasil diperbarui.' : 'Transaksi berhasil ditambahkan.');
      await refreshAll();
    } catch (err) {
      showToast(err.message, 'error');
    } finally {
      submitBtn.disabled = false;
    }
  });

  // Target modal logic
  function openNewTargetModal() {
    el.targetId.value = '';
    el.targetModalTitle.textContent = 'Tambah Target Tabungan';
    el.targetTitle.value = '';
    el.targetAmount.value = '';
    el.targetDeadline.value = '';
    openModal(el.targetModal);
  }

  function openEditTargetModal(target) {
    el.targetId.value = String(target.id);
    el.targetModalTitle.textContent = 'Edit Target Tabungan';
    el.targetTitle.value = target.title;
    el.targetAmount.value = String(target.target_amount);
    el.targetDeadline.value = target.deadline || '';
    openModal(el.targetModal);
  }

  el.btnOpenTargetModal.addEventListener('click', openNewTargetModal);

  el.targetForm.addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const id = el.targetId.value;
    const isEdit = Boolean(id);
    const submitBtn = document.getElementById('target-submit-btn');
    submitBtn.disabled = true;

    try {
      await apiFetch(CONFIG.endpoints.targets, {
        method: isEdit ? 'PUT' : 'POST',
        body: JSON.stringify({
          id: isEdit ? Number(id) : undefined,
          title: el.targetTitle.value.trim(),
          target_amount: parseInt(el.targetAmount.value || '0', 10),
          deadline: el.targetDeadline.value,
        }),
      });
      closeModal(el.targetModal);
      showToast(isEdit ? 'Target tabungan diperbarui.' : 'Target tabungan ditambahkan.');
      await loadTargets();
    } catch (err) {
      showToast(err.message, 'error');
    } finally {
      submitBtn.disabled = false;
    }
  });

  // Renderers (DOM safe - no untrusted innerHTML)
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
        const netStrong = document.createElement('strong');
        netStrong.textContent = formatRp(tx.net_saved);
        tdNet.appendChild(netStrong);

        const tdNote = document.createElement('td');
        tdNote.textContent = tx.note || '-';

        const tdAction = document.createElement('td');
        tdAction.className = 'text-center';
        const actionWrap = document.createElement('div');
        actionWrap.className = 'action-btns';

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
            await apiFetch(`${CONFIG.endpoints.transactions}?id=${encodeURIComponent(tx.id)}`, {
              method: 'DELETE',
            });
            showToast('Transaksi dihapus.');
            await refreshAll();
          } catch (err) {
            showToast(err.message, 'error');
          }
        });

        actionWrap.append(editBtn, delBtn);
        tdAction.appendChild(actionWrap);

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

    if (prevValue && availableMonths.includes(prevValue)) {
      el.filterMonth.value = prevValue;
    } else {
      el.filterMonth.value = '';
      state.filterMonth = '';
    }
    state.monthOptionsInitialized = true;
    updateExportLink();
  }

  function renderProjectionTargetEta() {
    const primaryTarget = state.targets[0] || null;
    const remaining = primaryTarget
      ? Math.max(0, primaryTarget.target_amount - state.totalNetAllTime)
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
        const monthsNeeded = Math.ceil((remaining / Number(monthly)) * 10) / 10;
        cell.textContent = `± ${monthsNeeded.toLocaleString('id-ID')} bulan`;
        return;
      }
      const minM = Number(cell.getAttribute('data-proj-min') || 0);
      const maxM = Number(cell.getAttribute('data-proj-max') || 0);
      if (minM > 0 && maxM > 0) {
        const fastMonths = Math.ceil((remaining / maxM) * 10) / 10;
        const slowMonths = Math.ceil((remaining / minM) * 10) / 10;
        cell.textContent = `± ${fastMonths.toLocaleString('id-ID')} – ${slowMonths.toLocaleString('id-ID')} bulan`;
      }
    });
  }

  function renderTargets(targets, totalNet) {
    state.targets = targets;
    state.totalNetAllTime = totalNet;
    el.targetsContainer.innerHTML = '';

    if (!targets.length) {
      const empty = document.createElement('div');
      empty.className = 'empty-state';
      empty.textContent = 'Belum ada target tabungan. Klik "+ Target Baru" untuk membuat target.';
      el.targetsContainer.appendChild(empty);
      renderProjectionTargetEta();
      return;
    }

    targets.forEach((target) => {
      const card = document.createElement('div');
      card.className = 'target-item';

      const top = document.createElement('div');
      top.className = 'target-item-top';

      const info = document.createElement('div');
      const title = document.createElement('h3');
      title.className = 'target-title';
      title.textContent = target.title;

      const meta = document.createElement('div');
      meta.className = 'target-meta';
      meta.textContent = target.deadline
        ? `Batas waktu: ${formatDateId(target.deadline)}`
        : 'Tanpa batas waktu';
      info.append(title, meta);

      const actions = document.createElement('div');
      actions.className = 'target-actions';

      const editBtn = document.createElement('button');
      editBtn.type = 'button';
      editBtn.className = 'btn btn-outline btn-sm';
      editBtn.textContent = 'Edit';
      editBtn.addEventListener('click', () => openEditTargetModal(target));

      const delBtn = document.createElement('button');
      delBtn.type = 'button';
      delBtn.className = 'btn btn-danger btn-sm';
      delBtn.textContent = 'Hapus';
      delBtn.addEventListener('click', async () => {
        if (!window.confirm(`Hapus target "${target.title}"?`)) return;
        try {
          await apiFetch(`${CONFIG.endpoints.targets}?id=${encodeURIComponent(target.id)}`, {
            method: 'DELETE',
          });
          showToast('Target tabungan dihapus.');
          await loadTargets();
        } catch (err) {
          showToast(err.message, 'error');
        }
      });

      actions.append(editBtn, delBtn);
      top.append(info, actions);

      const pctRaw = target.target_amount > 0 ? (totalNet / target.target_amount) * 100 : 0;
      const pctClamped = Math.max(0, Math.min(100, pctRaw));
      const remaining = Math.max(0, target.target_amount - totalNet);

      const track = document.createElement('div');
      track.className = 'progress-track';
      const fill = document.createElement('div');
      fill.className = 'progress-fill';
      fill.style.width = `${pctClamped.toFixed(1)}%`;
      track.appendChild(fill);

      const numbers = document.createElement('div');
      numbers.className = 'target-numbers';

      const leftNum = document.createElement('span');
      leftNum.textContent = `${formatRp(totalNet)} / ${formatRp(target.target_amount)} (${pctClamped.toFixed(1)}%)`;

      const rightNum = document.createElement('strong');
      rightNum.className = remaining === 0 ? 'text-success' : 'muted';
      rightNum.textContent = remaining === 0 ? 'Tercapai!' : `Kurang ${formatRp(remaining)}`;

      numbers.append(leftNum, rightNum);
      card.append(top, track, numbers);
      el.targetsContainer.appendChild(card);
    });

    renderProjectionTargetEta();
  }

  function updateExportLink() {
    const params = new URLSearchParams();
    if (state.filterMonth) params.set('month', state.filterMonth);
    if (state.filterSource) params.set('source', state.filterSource);
    const qs = params.toString();
    el.btnExportCsv.href = qs ? `${CONFIG.endpoints.exportCsv}?${qs}` : CONFIG.endpoints.exportCsv;
  }

  async function loadTransactions() {
    const params = new URLSearchParams();
    if (state.filterMonth) params.set('month', state.filterMonth);
    if (state.filterSource) params.set('source', state.filterSource);

    const url = params.toString()
      ? `${CONFIG.endpoints.transactions}?${params.toString()}`
      : CONFIG.endpoints.transactions;

    const data = await apiFetch(url);
    state.transactions = data.transactions || [];
    state.totalNetAllTime = data.overall_summary?.total_net_all_time || 0;

    renderMonthDropdown(data.available_months || []);
    renderTransactionsTable(state.transactions, data.filtered_summary || {});

    const overall = data.overall_summary || {};
    el.kpiTotalNet.textContent = formatRp(overall.total_net_all_time || 0);
    el.kpiMonthNet.textContent = formatRp(overall.current_month_net || 0);
    el.kpiMonthGross.textContent = formatRp(overall.current_month_gross || 0);
    el.kpiMonthGallons.textContent = String(overall.current_month_gallons || 0);
    el.kpiMonthExpense.textContent = formatRp(overall.current_month_expense || 0);
    el.kpiMonthLabel.textContent = formatMonthId(CONFIG.currentMonth);
  }

  async function loadTargets() {
    const data = await apiFetch(CONFIG.endpoints.targets);
    renderTargets(data.targets || [], data.total_net_saved || 0);
  }

  async function refreshAll() {
    await Promise.all([loadTransactions(), loadTargets()]);
  }

  // Filter events
  el.filterMonth.addEventListener('change', async () => {
    state.filterMonth = el.filterMonth.value;
    updateExportLink();
    try {
      await loadTransactions();
    } catch (err) {
      showToast(err.message, 'error');
    }
  });

  el.filterSource.addEventListener('change', async () => {
    state.filterSource = el.filterSource.value;
    updateExportLink();
    try {
      await loadTransactions();
    } catch (err) {
      showToast(err.message, 'error');
    }
  });

  // Change Password modal
  if (el.btnOpenPasswordModal && el.passwordModal && el.passwordForm) {
    el.btnOpenPasswordModal.addEventListener('click', () => {
      el.passwordForm.reset();
      openModal(el.passwordModal);
    });

    el.passwordForm.addEventListener('submit', async (ev) => {
      ev.preventDefault();
      const currentPwd = el.currentPassword.value;
      const newPwd = el.newPassword.value;
      const confirmPwd = el.confirmNewPassword.value;

      if (newPwd !== confirmPwd) {
        showToast('Konfirmasi password baru tidak cocok.', 'error');
        return;
      }

      const submitBtn = document.getElementById('password-submit-btn');
      submitBtn.disabled = true;
      try {
        const res = await apiFetch(CONFIG.endpoints.changePassword, {
          method: 'POST',
          body: JSON.stringify({
            current_password: currentPwd,
            new_password: newPwd,
            confirm_password: confirmPwd,
          }),
        });
        if (res && res.csrfToken) {
          CONFIG.csrfToken = res.csrfToken;
        }
        el.passwordForm.reset();
        closeModal(el.passwordModal);
        showToast('Password berhasil diperbarui.');
      } catch (err) {
        showToast(err.message, 'error');
      } finally {
        submitBtn.disabled = false;
      }
    });
  }

  // Real-time date sync & manual override controls
  if (el.quickDate) {
    el.quickDate.addEventListener('change', () => {
      const todayYmd = getLocalTodayYmd();
      state.isCustomQuickDate = Boolean(el.quickDate.value) && el.quickDate.value !== todayYmd;
      if (el.btnResetToday) {
        el.btnResetToday.hidden = !state.isCustomQuickDate;
      }
    });
  }

  if (el.btnResetToday) {
    el.btnResetToday.addEventListener('click', () => {
      state.isCustomQuickDate = false;
      el.quickDate.value = getLocalTodayYmd();
      el.btnResetToday.hidden = true;
    });
  }

  if (el.btnLogout) {
    el.btnLogout.addEventListener('click', async () => {
      el.btnLogout.disabled = true;
      try {
        await apiFetch(CONFIG.endpoints.logout, {
          method: 'POST',
          body: JSON.stringify({}),
        });
      } catch {
        // Tetap arahkan ke login meskipun sesi sudah habis
      } finally {
        window.location.replace('/login?logged_out=1');
      }
    });
  }

  // Init via session check
  async function bootstrap() {
    try {
      const res = await fetch(CONFIG.endpoints.me, {
        credentials: 'same-origin',
        headers: { Accept: 'application/json' },
      });
      if (!res.ok) {
        window.location.replace('/login');
        return;
      }
      const authData = await res.json();
      if (!authData || !authData.authenticated) {
        window.location.replace('/login');
        return;
      }

      CONFIG.csrfToken = authData.csrfToken || '';
      CONFIG.today = authData.today || getLocalTodayYmd();
      CONFIG.currentMonth = authData.currentMonth || CONFIG.today.slice(0, 7);
      state.filterMonth = CONFIG.currentMonth;

      if (el.currentUsername) {
        el.currentUsername.textContent = authData.user?.username || '-';
      }
      if (el.quickDate) {
        el.quickDate.value = CONFIG.today;
      }

      document.body.classList.remove('auth-pending');

      tickRealTimeClock();
      setInterval(tickRealTimeClock, 1000);
      updateQuickOrtuButton();
      updateQuickDepotPreview();
      updateExportLink();
      await refreshAll();
    } catch (err) {
      document.body.classList.remove('auth-pending');
      showToast(err.message || 'Gagal memuat data awal.', 'error');
    }
  }

  bootstrap();
})();
