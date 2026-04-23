// MindFlow - Корзина удалённых карт

// Инициализация
document.addEventListener('DOMContentLoaded', function() {
    loadCart();
    bindEvents();
});

// Загрузка корзины
function loadCart() {
    fetch('map_action.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({ action: 'get_cart' }).toString()
    }).then(r => r.json()).then(response => {
        if (response.status === 'success') {
            renderCart(response.data || []);
            updateSummary(response.data || []);
        } else {
            showNotification(response.message || 'Ошибка загрузки корзины', 'error');
        }
    }).catch(() => showNotification('Ошибка сети', 'error'));
}

function renderCart(cart) {
    const cartItems = document.getElementById('cartItems');
    const cartEmpty = document.getElementById('cartEmpty');
    const cartSummary = document.getElementById('cartSummary');

    if (!cartItems || !cartEmpty) return;

    if (cart.length === 0) {
        cartItems.style.display = 'none';
        cartEmpty.style.display = 'block';
        cartSummary.style.display = 'none';
        cartItems.innerHTML = '';
    } else {
        cartItems.style.display = 'flex';
        cartEmpty.style.display = 'none';
        cartSummary.style.display = 'block';

        cartItems.innerHTML = cart.map(item => `
            <div class="cart-item" data-map-id="${item.id}">
                <div class="item-image">
                    ${item.thumbnail
                        ? `<img src="${item.thumbnail}" alt="${item.title}" class="item-thumbnail">`
                        : `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="30" height="30">
                                <polyline points="3 6 5 6 21 6"/>
                                <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>
                           </svg>`
                    }
                </div>
                <div class="item-info">
                    <h4 class="item-name">${item.title}</h4>
                    ${item.category ? `<span class="item-category">${item.category}</span>` : ''}
                    <p class="item-description">${item.description}</p>
                    <div class="item-meta">
                        <span class="item-meta-item">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="14" height="14">
                                <circle cx="12" cy="12" r="10"/>
                                <polyline points="12 6 12 12 16 14"/>
                            </svg>
                            Удалена ${formatDate(item.deleted_at)}
                        </span>
                        <span class="item-meta-item item-days-left">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="14" height="14">
                                <circle cx="12" cy="12" r="10"/>
                                <polyline points="12 6 12 12 16 14"/>
                            </svg>
                            ${Math.max(0, computeDaysLeft(item.deleted_at))} дн. до удаления
                        </span>
                    </div>
                </div>
                <div class="item-controls">
                    <button type="button" class="restore-btn" data-map-id="${item.id}">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="16" height="16">
                            <polyline points="1 4 1 10 7 10"/>
                            <path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"/>
                        </svg>
                        Восстановить
                    </button>
                    <button type="button" class="delete-btn" data-map-id="${item.id}">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="16" height="16">
                            <polyline points="3 6 5 6 21 6"/>
                            <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>
                        </svg>
                        Удалить
                    </button>
                </div>
            </div>
        `).join('');
    }
}

function formatDate(dateString) {
    const date = new Date(dateString);
    return date.toLocaleDateString('ru-RU', { day: 'numeric', month: 'long' });
}

function updateSummary(cart) {
    const countEl = document.getElementById('summaryCount');
    const daysEl = document.getElementById('summaryDays');

    if (countEl) countEl.textContent = cart.length;
    if (daysEl) {
        const minDays = cart.length > 0 ? Math.min(...cart.map(item => computeDaysLeft(item.deleted_at))) : 30;
        daysEl.textContent = minDays;
        daysEl.style.color = minDays <= 7 ? '#e73c3c' : 'var(--text)';
    }
}

function computeDaysLeft(deletedAt) {
    if (!deletedAt) return 30;
    const deletedDate = new Date(deletedAt);
    const now = new Date();
    const diffMs = now.getTime() - deletedDate.getTime();
    const diffDays = Math.floor(diffMs / (1000 * 60 * 60 * 24));
    return Math.max(0, 30 - diffDays);
}

function bindEvents() {
    document.addEventListener('click', function(e) {
        if (e.target.closest('.restore-btn')) {
            const btn = e.target.closest('.restore-btn');
            const mapId = parseInt(btn.dataset.mapId, 10);
            restoreMap(mapId);
        }

        if (e.target.closest('.delete-btn')) {
            const btn = e.target.closest('.delete-btn');
            const mapId = parseInt(btn.dataset.mapId, 10);
            deleteMapPermanently(mapId);
        }
    });

    document.getElementById('clearCartBtn')?.addEventListener('click', clearCart);
    document.getElementById('restoreAllBtn')?.addEventListener('click', restoreAllMaps);
}

function restoreMap(mapId) {
    if (!mapId) return;

    fetch('map_action.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({ action: 'restore', map_id: mapId }).toString()
    }).then(r => r.json()).then(result => {
        if (result.status === 'success') {
            loadCart();
            showNotification(result.message, 'success');
        } else {
            showNotification(result.message || 'Ошибка при восстановлении', 'error');
        }
    }).catch(() => showNotification('Ошибка сети', 'error'));
}

function deleteMapPermanently(mapId) {
    if (!mapId) return;
    if (!confirm('Вы уверены, что хотите удалить эту карту навсегда? Это действие нельзя отменить.')) {
        return;
    }

    fetch('map_action.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({ action: 'delete_permanently', map_id: mapId }).toString()
    }).then(r => r.json()).then(result => {
        if (result.status === 'success') {
            loadCart();
            showNotification(result.message, 'success');
        } else {
            showNotification(result.message || 'Ошибка при удалении', 'error');
        }
    }).catch(() => showNotification('Ошибка сети', 'error'));
}

function restoreAllMaps() {
    if (!confirm('Восстановить все удалённые карты?')) {
        return;
    }

    fetch('map_action.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({ action: 'restore_all' }).toString()
    }).then(r => r.json()).then(result => {
        if (result.status === 'success') {
            loadCart();
            showNotification(result.message, 'success');
        } else {
            showNotification(result.message || 'Ошибка при восстановлении всех карт', 'error');
        }
    }).catch(() => showNotification('Ошибка сети', 'error'));
}

function clearCart() {
    if (!confirm('Вы уверены, что хотите очистить корзину? Все карты будут удалены навсегда.')) {
        return;
    }

    fetch('map_action.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({ action: 'clear_cart' }).toString()
    }).then(r => r.json()).then(result => {
        if (result.status === 'success') {
            loadCart();
            showNotification(result.message, 'success');
        } else {
            showNotification(result.message || 'Ошибка при очистке корзины', 'error');
        }
    }).catch(() => showNotification('Ошибка сети', 'error'));
}

function showNotification(message, type = 'info') {
    document.querySelectorAll('.cart-notification').forEach(n => n.remove());

    const notification = document.createElement('div');
    notification.className = `cart-notification cart-notification-${type}`;
    notification.textContent = message;
    Object.assign(notification.style, {
        position: 'fixed',
        bottom: '20px',
        right: '20px',
        padding: '12px 16px',
        borderRadius: '8px',
        background: type === 'error' ? '#e53e3e' : type === 'success' ? '#38a169' : '#2b6cb0',
        color: '#fff',
        zIndex: 9999,
        boxShadow: '0 8px 24px rgba(0,0,0,0.12)',
    });

    document.body.appendChild(notification);
    setTimeout(() => notification.remove(), 3000);
}
