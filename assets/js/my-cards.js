

class MyCardsManager {
  constructor() {
    this.cards = [];
    this.filteredCards = [];
    this.currentView = 'grid';

    this.init();
  }

  init() {
    this.loadCards();
    this.bindEvents();

    // Установим вид по активной кнопке (если есть)
    const activeViewBtn = document.querySelector('.view-btn.active');
    if (activeViewBtn?.dataset.view) {
      this.setView(activeViewBtn.dataset.view);
    } else {
      this.setView(this.currentView);
    }

    this.apply(); // фильтр + сортировка + рендер
  }

  loadCards() {
    this.cards = Array.from(document.querySelectorAll('.card-item'));
    this.filteredCards = [...this.cards];
  }

  bindEvents() {
    // Поиск
    document.getElementById('searchCards')?.addEventListener('input', () => this.apply());

    // Фильтр по статусу
    document.getElementById('filterStatus')?.addEventListener('change', () => this.apply());

    // Фильтр по категории
    document.getElementById('filterCategory')?.addEventListener('change', () => this.apply());

    // Сортировка
    document.getElementById('sortBy')?.addEventListener('change', () => this.apply());

    // Переключение вида
    document.querySelectorAll('.view-btn').forEach(btn => {
      btn.addEventListener('click', (e) => {
        document.querySelectorAll('.view-btn').forEach(b => b.classList.remove('active'));
        e.currentTarget.classList.add('active');
        this.setView(e.currentTarget.dataset.view);
      });
    });

    // Делегирование кликов внутри сетки (не привязываемся к конкретным карточкам)
    const grid = document.getElementById('cardsGrid');
    if (grid) {
      grid.addEventListener('click', (e) => {
        // Удаление → в корзину
        const delBtn = e.target.closest('.btn-delete');
        if (delBtn) {
          e.preventDefault();
          e.stopPropagation();

          const card = delBtn.closest('.card-item');
          if (!card) return;

          const mapId = Number(delBtn.dataset.mapId || card.dataset.mapId || 0);
          const mapTitle = delBtn.dataset.mapTitle
            || card.querySelector('.card-title')?.textContent
            || 'эту карту';

          this.moveToCart(mapId, mapTitle);
          return;
        }

        // Архивирование
        const archBtn = e.target.closest('.btn-archive');
        if (archBtn) {
          e.preventDefault();
          e.stopPropagation();

          const card = archBtn.closest('.card-item');
          if (!card) return;

          this.toggleArchive(card);
          this.apply(); // если стоит фильтр по статусу — сразу обновим
          return;
        }

        // Клик по карточке → открыть (если не клик по action button)
        const card = e.target.closest('.card-item');
        if (card && !e.target.closest('.action-btn')) {
          const href = card.dataset.mapHref || card.dataset.mapHref;
          if (href) {
            window.location.href = href;
          }
        }
      });
    }
  }

  // ---------- filtering + sorting ----------

  apply() {
    this.filterCards();
    this.sortCards();
    this.renderCards();
  }

  filterCards() {
    const searchTerm = (document.getElementById('searchCards')?.value || '').trim().toLowerCase();
    const statusFilter = document.getElementById('filterStatus')?.value || 'all';
    const categoryFilter = document.getElementById('filterCategory')?.value || 'all';

    this.filteredCards = this.cards.filter(card => {
      const status = card.dataset.status || 'active';
      const category = (card.dataset.category || '').toLowerCase();

      const title = (card.querySelector('.card-title')?.textContent || '').toLowerCase();
      const description = (card.querySelector('.card-description')?.textContent || '').toLowerCase();

      const matchesSearch = !searchTerm || title.includes(searchTerm) || description.includes(searchTerm);
      const matchesStatus = statusFilter === 'all' || status === statusFilter;
      const matchesCategory = categoryFilter === 'all' || category === categoryFilter.toLowerCase();

      return matchesSearch && matchesStatus && matchesCategory;
    });
  }

  parseDate(value) {
    if (!value) return 0;
    // поддержка "YYYY-MM-DD HH:mm" и "YYYY-MM-DD"
    const s = String(value).trim().replace(' ', 'T');
    const t = Date.parse(s);
    return Number.isFinite(t) ? t : 0;
  }

  sortCards() {
    const sortBy = document.getElementById('sortBy')?.value || 'modified';

    this.filteredCards.sort((a, b) => {
      switch (sortBy) {
        case 'created': {
          return this.parseDate(b.dataset.createdAt) - this.parseDate(a.dataset.createdAt);
        }
        case 'modified': {
          // Важно: нужно data-modified-at в PHP
          const bm = this.parseDate(b.dataset.modifiedAt) || this.parseDate(b.dataset.createdAt);
          const am = this.parseDate(a.dataset.modifiedAt) || this.parseDate(a.dataset.createdAt);
          return bm - am;
        }
        case 'name': {
          const nameA = (a.querySelector('.card-title')?.textContent || '').trim();
          const nameB = (b.querySelector('.card-title')?.textContent || '').trim();
          return nameA.localeCompare(nameB, 'ru', { sensitivity: 'base' });
        }
        case 'nodes': {
          // Важно: нужно data-nodes в PHP
          const nodesA = Number(a.dataset.nodes || 0);
          const nodesB = Number(b.dataset.nodes || 0);
          return nodesB - nodesA;
        }
        default:
          return 0;
      }
    });
  }

  setView(view) {
    this.currentView = view;

    const grid = document.getElementById('cardsGrid');
    if (!grid) return;

    grid.classList.remove('view-grid', 'view-list');
    grid.classList.add(`view-${view}`);

    // (если CSS у тебя завязан на .view-list без префикса)
    // grid.classList.toggle('view-list', view === 'list');
  }

  renderCards() {
    const grid = document.getElementById('cardsGrid');
    const emptyState = document.getElementById('emptyState');
    if (!grid) return;

    // 1) Спрячем все
    this.cards.forEach(card => { card.style.display = 'none'; });

    // 2) Покажем и упорядочим отфильтрованные
    this.filteredCards.forEach(card => {
      card.style.display = '';
    });

    // Переставим DOM так, чтобы видимые шли в нужном порядке
    // + остальные (скрытые) добавим в конец, чтобы в будущем при смене фильтра порядок был предсказуемый
    const set = new Set(this.filteredCards);
    const rest = this.cards.filter(c => !set.has(c));

    [...this.filteredCards, ...rest].forEach(card => grid.appendChild(card));

    if (emptyState) {
      emptyState.style.display = this.filteredCards.length === 0 ? 'flex' : 'none';
    }
  }

  // ---------- cart (localStorage) ----------

  moveToCart(mapId, mapTitle) {
    if (!mapId) return;

    if (!confirm(`Переместить карту "${mapTitle}" в корзину?\n\nКарта будет храниться в корзине 30 дней, после чего удалится навсегда.`)) {
      return;
    }

    fetch('map_action.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: new URLSearchParams({ action: 'delete', map_id: mapId }).toString()
    }).then(r => r.json()).then(result => {
      if (result.status === 'success') {
        const card = document.querySelector(`.card-item[data-map-id="${mapId}"]`);
        if (card) {
          card.remove();
          this.loadCards();
          this.apply();
        }
        this.showNotification(result.message, 'success');
      } else {
        this.showNotification(result.message || 'Ошибка при удалении карты', 'error');
      }
    }).catch(() => this.showNotification('Ошибка сети', 'error'));
  }

  toggleArchive(card) {
    const currentStatus = card.dataset.status || 'active';
    const newStatus = currentStatus === 'active' ? 'archived' : 'active';
    const action = currentStatus === 'active' ? 'archive' : 'restore';
    const mapId = Number(card.dataset.mapId || 0);
    if (!mapId) return;

    fetch('map_action.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: new URLSearchParams({ action, map_id: mapId }).toString()
    }).then(r => r.json()).then(result => {
      if (result.status === 'success') {
        card.dataset.status = newStatus;
        const statusBadge = card.querySelector('.card-status');
        if (statusBadge) {
          statusBadge.textContent = newStatus === 'active' ? 'Активна' : 'Архив';
          statusBadge.className = `card-status status-${newStatus}`;
        }
        this.apply();
        this.showNotification(result.message, 'success');
      } else {
        this.showNotification(result.message || 'Ошибка при изменении статуса', 'error');
      }
    }).catch(() => this.showNotification('Ошибка сети', 'error'));
  }

  showNotification(message, type = 'info') {
    document.querySelectorAll('.notification').forEach(n => n.remove());

    const notification = document.createElement('div');
    notification.className = `notification notification-${type}`;
    notification.textContent = message;

    document.body.appendChild(notification);

    setTimeout(() => notification.classList.add('show'), 10);
    setTimeout(() => {
      notification.classList.remove('show');
      setTimeout(() => notification.remove(), 300);
    }, 3000);
  }
}

document.addEventListener('DOMContentLoaded', () => {
  new MyCardsManager();
});