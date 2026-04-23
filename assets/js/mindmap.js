(() => {
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));

  // ---------- storage ----------
  const STORAGE_KEY = 'mindflow.maps.v1';

  function loadAllMaps() {
    try {
      const raw = localStorage.getItem(STORAGE_KEY);
      const arr = raw ? JSON.parse(raw) : [];
      return Array.isArray(arr) ? arr : [];
    } catch {
      return [];
    }
  }

  function saveAllMaps(maps) {
    localStorage.setItem(STORAGE_KEY, JSON.stringify(maps));
  }

  function getMapById(id) {
    const maps = loadAllMaps();
    return maps.find(m => m.id === id) || null;
  }

  function upsertMap(map) {
    const maps = loadAllMaps();
    const idx = maps.findIndex(m => m.id === map.id);
    if (idx >= 0) maps[idx] = map;
    else maps.push(map);
    maps.sort((a, b) => (b.updatedAt || 0) - (a.updatedAt || 0));
    saveAllMaps(maps);
  }

  function makeId() {
    return 'm_' + Math.random().toString(16).slice(2) + Date.now().toString(16);
  }

  // ---------- dom ----------
  const app = $('#dashboardApp');
  const canvas = $('#mindmapCanvas');
  const nodesLayer = $('#nodesLayer');
  const edgesSvg = $('#connectionsLayer');
  const grid = $('#gridOverlay');

  const mapTitleEl = $('#mapTitle');
  const saveBadge = $('#saveBadge');
  const zoomLevelEl = $('#zoomLevel');
  const notification = $('#appNotification');

  const metaModal = $('#metaModal');
  const metaForm = $('#metaForm');
  const metaModalTitle = $('#metaModalTitle');
  const metaCategory = $('#metaCategory');
  const metaTitle = $('#metaTitle');
  const metaDescription = $('#metaDescription');

  const styleModal = $('#styleModal');
  const importFile = $('#importFile');

  // ---------- state ----------
  const state = {
    mapId: (app?.dataset.mapId || '').trim() || null,
    meta: { category: '', title: '', description: '' },
    data: { version: 1, nodes: [], edges: [] },
    tool: 'select',
    selectedNodeId: null,
    connectFrom: null,
    zoom: 1,
    dirty: false,
    history: [],
    future: []
  };

  // ---------- utils ----------
  function toast(text, type = 'info') {
    if (!notification) return;
    notification.className = `notification notification-${type}`;
    notification.textContent = text;
    notification.classList.add('show');
    clearTimeout(toast._t);
    toast._t = setTimeout(() => notification.classList.remove('show'), 2200);
  }

  function setDirty(v) {
    state.dirty = v;
    saveBadge.textContent = v ? 'не сохранено' : 'сохранено';
    saveBadge.classList.toggle('is-dirty', v);
  }

  function deepClone(o) {
    return JSON.parse(JSON.stringify(o));
  }

  function pushHistory() {
    state.history.push(deepClone({ meta: state.meta, data: state.data }));
    if (state.history.length > 80) state.history.shift();
    state.future = [];
  }

  function undo() {
    if (state.history.length === 0) return;
    const current = deepClone({ meta: state.meta, data: state.data });
    state.future.push(current);
    const prev = state.history.pop();
    state.meta = prev.meta;
    state.data = prev.data;
    renderAll();
    setDirty(true);
  }

  function redo() {
    if (state.future.length === 0) return;
    const current = deepClone({ meta: state.meta, data: state.data });
    state.history.push(current);
    const next = state.future.pop();
    state.meta = next.meta;
    state.data = next.data;
    renderAll();
    setDirty(true);
  }

  function openModal(modal) {
    modal.classList.add('is-active');
    modal.setAttribute('aria-hidden', 'false');
  }

  function closeModal(modal) {
    modal.classList.remove('is-active');
    modal.setAttribute('aria-hidden', 'true');
  }

  function genNodeId() {
    return 'n_' + Math.random().toString(16).slice(2) + Date.now().toString(16);
  }

  function canvasToMapXY(ev) {
    const r = canvas.getBoundingClientRect();
    const x = (ev.clientX - r.left + canvas.scrollLeft) / state.zoom;
    const y = (ev.clientY - r.top + canvas.scrollTop) / state.zoom;
    return { x: Math.max(0, x), y: Math.max(0, y) };
  }

  function getNodeById(id) {
    return state.data.nodes.find(n => n.id === id) || null;
  }

  function selectNode(id) {
    state.selectedNodeId = id;
    renderNodes();
  }

  function nodeCenter(n) {
    const el = nodesLayer.querySelector(`.mindmap-node[data-id="${CSS.escape(n.id)}"]`);
    const w = el ? el.offsetWidth : 140;
    const h = el ? el.offsetHeight : 70;
    return { cx: n.x + w / 2, cy: n.y + h / 2 };
  }

  // ---------- render ----------
  let ro = null;

  function renderEdges() {
    edgesSvg.innerHTML = '';
    edgesSvg.style.transformOrigin = '0 0';
    edgesSvg.style.transform = `scale(${state.zoom})`;

    for (const e of state.data.edges) {
      const from = getNodeById(e.from);
      const to = getNodeById(e.to);
      if (!from || !to) continue;

      const a = nodeCenter(from);
      const b = nodeCenter(to);

      const line = document.createElementNS('http://www.w3.org/2000/svg', 'line');
      line.setAttribute('x1', a.cx);
      line.setAttribute('y1', a.cy);
      line.setAttribute('x2', b.cx);
      line.setAttribute('y2', b.cy);
      line.setAttribute('stroke', '#252525');
      line.setAttribute('stroke-opacity', '0.35');
      line.setAttribute('stroke-width', '2');
      line.setAttribute('stroke-linecap', 'round');
      edgesSvg.appendChild(line);
    }
  }

  function installResizeObservers() {
    if (ro) ro.disconnect();
    ro = new ResizeObserver(() => {
      requestAnimationFrame(renderEdges);
    });
    $$('.mindmap-node', nodesLayer).forEach(el => ro.observe(el));
  }

  function renderNodes() {
    nodesLayer.innerHTML = '';
    nodesLayer.style.transformOrigin = '0 0';
    nodesLayer.style.transform = `scale(${state.zoom})`;

    for (const n of state.data.nodes) {
      const el = document.createElement('div');
      el.className = 'mindmap-node';
      el.dataset.id = n.id;

      if (n.type === 'root') el.classList.add('root-node');
      if (n.variant === 'accent') el.classList.add('accent-node');
      if (n.variant === 'note') el.classList.add('note-node');

      if (n.id === state.selectedNodeId) el.classList.add('selected');
      if (state.connectFrom === n.id) el.classList.add('connect-from');

      el.style.left = `${n.x}px`;
      el.style.top = `${n.y}px`;

      const handle = document.createElement('div');
      handle.className = 'node-handle';
      handle.title = 'Перетащить';
      handle.textContent = '⋮⋮';

      const content = document.createElement('div');
      content.className = 'node-content';
      content.contentEditable = 'true';
      content.spellcheck = false;
      content.textContent = n.text || '';

      el.append(handle, content);
      nodesLayer.appendChild(el);
    }

    installResizeObservers();
  }

  function renderAll() {
    mapTitleEl.textContent = state.meta.title || 'Без названия';
    zoomLevelEl.textContent = `${Math.round(state.zoom * 100)}%`;

    metaCategory.value = state.meta.category || '';
    metaTitle.value = state.meta.title || '';
    metaDescription.value = state.meta.description || '';

    renderNodes();
    renderEdges();
  }

  // ---------- actions ----------
  function addNodeAt(x, y, variant = 'default') {
    pushHistory();

    const id = genNodeId();
    const node = {
      id,
      type: state.data.nodes.length === 0 ? 'root' : 'node',
      x: Math.round(x),
      y: Math.round(y),
      text: state.data.nodes.length === 0 ? (state.meta.title || 'Тема') : 'Новый узел',
      variant
    };

    state.data.nodes.push(node);
    state.selectedNodeId = id;
    state.connectFrom = null;

    setDirty(true);
    renderAll();
  }

  function deleteSelected() {
    const id = state.selectedNodeId;
    if (!id) return;

    pushHistory();
    state.data.nodes = state.data.nodes.filter(n => n.id !== id);
    state.data.edges = state.data.edges.filter(e => e.from !== id && e.to !== id);
    state.selectedNodeId = null;
    state.connectFrom = null;

    setDirty(true);
    renderAll();
  }

  function duplicateSelected() {
    const n = getNodeById(state.selectedNodeId);
    if (!n) return;

    pushHistory();

    const copy = deepClone(n);
    copy.id = genNodeId();
    copy.x += 30;
    copy.y += 30;
    if (copy.type === 'root') copy.type = 'node';

    state.data.nodes.push(copy);
    state.selectedNodeId = copy.id;

    setDirty(true);
    renderAll();
  }

  function toggleGrid() {
    const visible = grid.style.display !== 'none';
    grid.style.display = visible ? 'none' : 'block';
  }

  function centerView() {
    canvas.scrollLeft = 700;
    canvas.scrollTop = 700;
  }

  function zoomTo(next) {
    state.zoom = Math.min(1.6, Math.max(0.5, next));
    renderAll();
  }

  function setNodeVariant(variant) {
    const n = getNodeById(state.selectedNodeId);
    if (!n) {
      toast('Сначала выберите узел', 'info');
      return;
    }
    pushHistory();
    n.variant = variant;
    setDirty(true);
    renderAll();
  }

  function ensureMetaForSave() {
    if (!state.meta.title.trim()) {
      metaModalTitle.textContent = 'Сведения о карте';
      openModal(metaModal);
      return false;
    }
    return true;
  }

  function saveToLocalStorage() {
    if (!ensureMetaForSave()) return;

    // если карта новая — выдаём id
    if (!state.mapId) state.mapId = makeId();

    // Обновим root node, если есть (его текст = title)
    const root = state.data.nodes.find(n => n.type === 'root');
    if (root) root.text = state.meta.title;

    const now = Date.now();
    const existing = state.mapId ? getMapById(state.mapId) : null;

    const map = {
      id: state.mapId,
      meta: deepClone(state.meta),
      data: deepClone(state.data),
      createdAt: existing?.createdAt || now,
      updatedAt: now
    };

    upsertMap(map);
    setDirty(false);

    // обновим URL
    const url = new URL(window.location.href);
    url.searchParams.set('map_id', String(state.mapId));
    window.history.replaceState({}, '', url.toString());

    toast('Сохранено', 'success');
  }

  function exportJSON() {
    const payload = {
      id: state.mapId || null,
      meta: state.meta,
      data: state.data
    };
    const blob = new Blob([JSON.stringify(payload, null, 2)], { type: 'application/json;charset=utf-8' });
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = (state.meta.title ? state.meta.title : 'mindmap') + '.json';
    a.click();
    URL.revokeObjectURL(a.href);
  }

  async function importJSON(file) {
    const text = await file.text();
    const obj = JSON.parse(text);

    if (!obj || typeof obj !== 'object' || !obj.data || !Array.isArray(obj.data.nodes)) {
      toast('Некорректный файл', 'error');
      return;
    }

    pushHistory();

    state.mapId = null; // импортируем как новую карту, пока не сохранили
    state.meta = {
      category: String(obj.meta?.category || ''),
      title: String(obj.meta?.title || 'Импортированная карта'),
      description: String(obj.meta?.description || '')
    };
    state.data = obj.data;

    setDirty(true);
    renderAll();
    toast('Импорт выполнен (сохраните карту)', 'info');
  }

  function newMap() {
    if (state.dirty && !confirm('Есть несохранённые изменения. Создать новую карту?')) return;

    state.mapId = null;
    state.meta = { category: '', title: '', description: '' };
    state.data = { version: 1, nodes: [], edges: [] };
    state.selectedNodeId = null;
    state.connectFrom = null;
    state.zoom = 1;
    state.history = [];
    state.future = [];
    setDirty(true);

    renderAll();
    metaModalTitle.textContent = 'Создать карту';
    openModal(metaModal);
  }

  // ---------- events ----------
  document.addEventListener('click', (ev) => {
    const toolBtn = ev.target.closest('.toolbar-btn[data-tool]');
    if (toolBtn) {
      $$('.toolbar-btn[data-tool]').forEach(b => b.classList.remove('active'));
      toolBtn.classList.add('active');
      state.tool = toolBtn.dataset.tool;
      state.connectFrom = null;
      renderNodes();
      return;
    }

    const act = ev.target.closest('[data-action]')?.dataset.action;
    if (act) {
      if (act === 'undo') undo();
      if (act === 'redo') redo();
      if (act === 'delete') deleteSelected();
      if (act === 'duplicate') duplicateSelected();
      if (act === 'grid') toggleGrid();
      if (act === 'center') centerView();
      if (act === 'zoom-in') zoomTo(state.zoom + 0.1);
      if (act === 'zoom-out') zoomTo(state.zoom - 0.1);
      if (act === 'meta') openModal(metaModal);
      if (act === 'save') saveToLocalStorage();
      if (act === 'export-json') exportJSON();
      if (act === 'new') newMap();
      if (act === 'style') openModal(styleModal);
      return;
    }

    if (ev.target.closest('[data-close-modal]')) {
      closeModal(ev.target.closest('.modal-overlay'));
      return;
    }

    if (ev.target.classList.contains('modal-overlay')) {
      closeModal(ev.target);
      return;
    }

    const sw = ev.target.closest('[data-variant]');
    if (sw && sw.classList.contains('node-style-swatch')) {
      setNodeVariant(sw.dataset.variant);
      return;
    }
  });

  // canvas click logic (add/select/connect)
  canvas.addEventListener('click', (ev) => {
    const nodeEl = ev.target.closest('.mindmap-node');
    if (nodeEl) {
      const id = nodeEl.dataset.id;

      if (state.tool === 'connect') {
        if (!state.connectFrom) {
          state.connectFrom = id;
          renderNodes();
          return;
        }
        if (state.connectFrom && state.connectFrom !== id) {
          const exists = state.data.edges.some(e => e.from === state.connectFrom && e.to === id);
          if (!exists) {
            pushHistory();
            state.data.edges.push({ from: state.connectFrom, to: id });
            setDirty(true);
          }
          state.connectFrom = null;
          renderAll();
          return;
        }
      }

      selectNode(id);
      return;
    }

    // click empty
    state.selectedNodeId = null;
    state.connectFrom = null;
    renderNodes();

    if (state.tool === 'node' || state.tool === 'note') {
      const { x, y } = canvasToMapXY(ev);
      addNodeAt(x, y, state.tool === 'note' ? 'note' : 'default');
      return;
    }
  });

  // drag node by handle
  let drag = null;

  nodesLayer.addEventListener('mousedown', (ev) => {
    const handle = ev.target.closest('.node-handle');
    if (!handle) return;
    if (state.tool !== 'select') return;

    const nodeEl = handle.closest('.mindmap-node');
    if (!nodeEl) return;

    const id = nodeEl.dataset.id;
    const n = getNodeById(id);
    if (!n) return;

    selectNode(id);
    pushHistory();

    drag = {
      id,
      startX: ev.clientX,
      startY: ev.clientY,
      origX: n.x,
      origY: n.y
    };

    ev.preventDefault();
  });

  window.addEventListener('mousemove', (ev) => {
    if (!drag) return;
    const n = getNodeById(drag.id);
    if (!n) return;

    const dx = (ev.clientX - drag.startX) / state.zoom;
    const dy = (ev.clientY - drag.startY) / state.zoom;

    n.x = Math.round(drag.origX + dx);
    n.y = Math.round(drag.origY + dy);

    const el = nodesLayer.querySelector(`.mindmap-node[data-id="${CSS.escape(n.id)}"]`);
    if (el) {
      el.style.left = `${n.x}px`;
      el.style.top = `${n.y}px`;
    }
    renderEdges();
    setDirty(true);
  });

  window.addEventListener('mouseup', () => { drag = null; });

  // pan with hand tool
  let pan = null;
  canvas.addEventListener('mousedown', (ev) => {
    if (state.tool !== 'hand') return;
    if (ev.target.closest('.mindmap-node')) return;

    pan = { x: ev.clientX, y: ev.clientY, sx: canvas.scrollLeft, sy: canvas.scrollTop };
    canvas.style.cursor = 'grabbing';
  });

  window.addEventListener('mousemove', (ev) => {
    if (!pan) return;
    const dx = ev.clientX - pan.x;
    const dy = ev.clientY - pan.y;
    canvas.scrollLeft = pan.sx - dx;
    canvas.scrollTop = pan.sy - dy;
  });

  window.addEventListener('mouseup', () => {
    if (!pan) return;
    pan = null;
    canvas.style.cursor = '';
  });

  // text edit
  nodesLayer.addEventListener('input', (ev) => {
    const nodeEl = ev.target.closest('.mindmap-node');
    if (!nodeEl) return;
    const id = nodeEl.dataset.id;
    const n = getNodeById(id);
    if (!n) return;

    if (ev.target.classList.contains('node-content')) {
      n.text = ev.target.textContent;
      setDirty(true);
    }
  });

  // shortcuts
  window.addEventListener('keydown', (ev) => {
    if (ev.key === 'Escape') {
      $$('.modal-overlay.is-active').forEach(closeModal);
      state.connectFrom = null;
      renderNodes();
    }

    if ((ev.ctrlKey || ev.metaKey) && ev.key.toLowerCase() === 's') {
      ev.preventDefault();
      saveToLocalStorage();
    }

    if ((ev.ctrlKey || ev.metaKey) && ev.key.toLowerCase() === 'z') {
      ev.preventDefault();
      undo();
    }

    if ((ev.ctrlKey || ev.metaKey) && ev.key.toLowerCase() === 'y') {
      ev.preventDefault();
      redo();
    }

    if (ev.key === 'Delete' || ev.key === 'Backspace') {
      const a = document.activeElement;
      if (a && (a.tagName === 'INPUT' || a.tagName === 'TEXTAREA' || a.isContentEditable)) return;
      deleteSelected();
    }
  });

  // meta submit
  metaForm.addEventListener('submit', (ev) => {
    ev.preventDefault();

    state.meta = {
      category: metaCategory.value.trim(),
      title: metaTitle.value.trim(),
      description: metaDescription.value.trim()
    };

    // если есть root — синхронизируем
    const root = state.data.nodes.find(n => n.type === 'root');
    if (root) root.text = state.meta.title || root.text;

    setDirty(true);
    renderAll();
    closeModal(metaModal);
  });

  // import
  importFile.addEventListener('change', async (ev) => {
    const file = ev.target.files?.[0];
    if (!file) return;
    try {
      await importJSON(file);
    } catch {
      toast('Не удалось импортировать', 'error');
    } finally {
      importFile.value = '';
    }
  });

  // zoom ctrl+wheel
  canvas.addEventListener('wheel', (ev) => {
    if (!(ev.ctrlKey || ev.metaKey)) return;
    ev.preventDefault();
    const delta = ev.deltaY > 0 ? -0.08 : 0.08;
    zoomTo(state.zoom + delta);
  }, { passive: false });

  // init
  function initGrid() {
    grid.style.display = 'none';
    grid.style.backgroundImage =
      'linear-gradient(to right, rgba(0,0,0,0.06) 1px, transparent 1px), ' +
      'linear-gradient(to bottom, rgba(0,0,0,0.06) 1px, transparent 1px)';
    grid.style.backgroundSize = '40px 40px';
  }

  function loadMapOrStart() {
    initGrid();

    if (state.mapId) {
      const stored = getMapById(state.mapId);
      if (stored) {
        state.meta = stored.meta || state.meta;
        state.data = stored.data || state.data;
        setDirty(false);
        pushHistory();
        renderAll();
        centerView();
        return;
      }
      toast('Карта не найдена в этом браузере', 'error');
      state.mapId = null;
    }

    // новый сценарий
    state.meta = { category: '', title: '', description: '' };
    state.data = { version: 1, nodes: [], edges: [] };
    setDirty(true);
    pushHistory();
    renderAll();
    centerView();

    metaModalTitle.textContent = 'Создать карту';
    openModal(metaModal);
  }

  loadMapOrStart();
})();