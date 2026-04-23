(function() {
    // Читаем сохраненные настройки или ставим дефолтные
    const theme = localStorage.getItem('mf-theme') || 'light';
    const btnSize = localStorage.getItem('mf-btn-size') || 'medium';
    const fontSize = localStorage.getItem('mf-font-size') || 'medium';

    // Применяем их к тегу html
    const html = document.documentElement;
    html.setAttribute('data-theme', theme);
    html.setAttribute('data-button-size', btnSize);
    html.setAttribute('data-font-size', fontSize);
})();

// Обработчик для закрытия бургер-меню по клику на overlay
document.addEventListener('DOMContentLoaded', function() {
    const overlay = document.querySelector('.nav-overlay');
    const toggle = document.getElementById('nav-toggle');
    if (overlay && toggle) {
        overlay.addEventListener('click', function() {
            toggle.checked = false;
        });
    }

    ensurePageLoader();
    hidePageLoader();
});

function ensurePageLoader() {
    let loader = document.getElementById('page-loader');
    if (loader) {
        return loader;
    }

    loader = document.createElement('div');
    loader.id = 'page-loader';
    loader.className = 'page-loader hidden';
    loader.innerHTML = `
        <div class="loader-box">
            <div class="spinner"></div>
            <div class="loader-text">Загрузка...</div>
        </div>
    `;
    document.body.appendChild(loader);
    return loader;
}

function showPageLoader(text = 'Загрузка...') {
    const loader = ensurePageLoader();
    const textNode = loader.querySelector('.loader-text');
    if (textNode) {
        textNode.textContent = text;
    }
    loader.classList.remove('hidden');
}

function hidePageLoader() {
    const loader = ensurePageLoader();
    loader.classList.add('hidden');
}
