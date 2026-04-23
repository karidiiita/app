document.addEventListener('DOMContentLoaded', () => {
    const html = document.documentElement;

    // Функция для обновления активной кнопки в группе
    const updateActiveButton = (groupClass, activeValue, attrName) => {
        document.querySelectorAll(`.${groupClass} button`).forEach(btn => {
            const val = btn.getAttribute(attrName);
            if (val === activeValue) btn.classList.add('active');
            else btn.classList.remove('active');
        });
    };

    // 1. Инициализация кнопок при загрузке страницы
    updateActiveButton('theme-selector', html.getAttribute('data-theme'), 'data-theme');
    updateActiveButton('button-size-selector', html.getAttribute('data-button-size'), 'data-size');
    updateActiveButton('font-size-selector', html.getAttribute('data-font-size'), 'data-font');

    // 2. Обработка кликов
    document.addEventListener('click', (e) => {
        // Смена темы
        const themeBtn = e.target.closest('.theme-btn');
        if (themeBtn) {
            const val = themeBtn.dataset.theme;
            localStorage.setItem('mf-theme', val);
            html.setAttribute('data-theme', val);
            updateActiveButton('theme-selector', val, 'data-theme');
        }

        // Размер кнопок
        const sizeBtn = e.target.closest('.button-size-selector .size-btn');
        if (sizeBtn) {
            const val = sizeBtn.dataset.size;
            localStorage.setItem('mf-btn-size', val);
            html.setAttribute('data-button-size', val);
            updateActiveButton('button-size-selector', val, 'data-size');
        }

        // Размер шрифта
        const fontBtn = e.target.closest('.font-size-selector .size-btn');
        if (fontBtn) {
            const val = fontBtn.dataset.font;
            localStorage.setItem('mf-font-size', val);
            html.setAttribute('data-font-size', val);
            updateActiveButton('font-size-selector', val, 'data-font');
        }
    });

    // Сброс настроек
    document.getElementById('resetSettings')?.addEventListener('click', () => {
        if(confirm('Сбросить все настройки?')) {
            localStorage.clear();
            location.reload();
        }
    });
});