/**
 * MindFlow - Страница помощи
 * Исправленная версия с отладкой
 */

console.log('help.js загружен');

document.addEventListener('DOMContentLoaded', function() {
    console.log('DOM загружен, инициализация...');
    initFaqAccordion();
    initFaqSearch();
    initCategoryTabs();
    initPopularFaqs();
    console.log('Инициализация завершена');
});

// Аккордеон для FAQ
function initFaqAccordion() {
    console.log('Инициализация аккордеона...');
    
    const faqQuestions = document.querySelectorAll('.faq-question');
    console.log('Найдено вопросов:', faqQuestions.length);
    
    faqQuestions.forEach(function(button) {
        button.addEventListener('click', function(e) {
            e.preventDefault();
            console.log('Клик по вопросу:', this.querySelector('.question-text').textContent);
            
            const faqItem = this.closest('.faq-item');
            const isExpanded = this.getAttribute('aria-expanded') === 'true';
            
            // Закрыть все остальные
            document.querySelectorAll('.faq-item').forEach(function(item) {
                const btn = item.querySelector('.faq-question');
                btn.setAttribute('aria-expanded', 'false');
                item.classList.remove('is-active');
            });
            
            // Переключить текущий
            if (!isExpanded) {
                this.setAttribute('aria-expanded', 'true');
                faqItem.classList.add('is-active');
                console.log('Открыт вопрос');
            } else {
                console.log('Закрыт вопрос');
            }
        });
        
        // Добавим визуальный эффект при наведении
        button.addEventListener('mouseenter', function() {
            this.style.color = '#86d3d4';
        });
        
        button.addEventListener('mouseleave', function() {
            this.style.color = '';
        });
    });
    
    console.log('Аккордеон инициализирован');
}

// Поиск по FAQ
function initFaqSearch() {
    const searchInput = document.getElementById('faqSearch');
    if (!searchInput) {
        console.log('Поиск не найден');
        return;
    }
    
    console.log('Поиск найден');
    
    searchInput.addEventListener('input', function(e) {
        const searchTerm = e.target.value.toLowerCase().trim();
        console.log('Поиск:', searchTerm);
        
        document.querySelectorAll('.faq-item').forEach(function(item) {
            const question = item.querySelector('.question-text').textContent.toLowerCase();
            const answer = item.querySelector('.faq-answer p').textContent.toLowerCase();
            
            const matches = question.includes(searchTerm) || answer.includes(searchTerm);
            item.style.display = matches ? '' : 'none';
        });
    });
}

// Фильтрация по категориям
function initCategoryTabs() {
    console.log('Инициализация категорий...');
    
    document.querySelectorAll('.category-tab').forEach(function(tab) {
        tab.addEventListener('click', function(e) {
            e.preventDefault();
            console.log('Клик по категории:', this.dataset.category);
            
            document.querySelectorAll('.category-tab').forEach(function(t) {
                t.classList.remove('active');
            });
            this.classList.add('active');
            
            const category = this.dataset.category;
            
            document.querySelectorAll('.faq-item').forEach(function(item) {
                if (category === 'all' || item.dataset.category === category) {
                    item.style.display = '';
                } else {
                    item.style.display = 'none';
                }
            });
        });
    });
    
    console.log('Категории инициализированы');
}

// Клик по популярному вопросу
function initPopularFaqs() {
    console.log('Инициализация популярных вопросов...');
    
    document.querySelectorAll('.popular-faq-item').forEach(function(item) {
        item.addEventListener('click', function(e) {
            e.preventDefault();
            const faqId = this.dataset.faqId;
            console.log('Клик по популярному вопросу ID:', faqId);
            
            const faqElement = document.querySelector('.faq-item[data-id="' + faqId + '"]');
            
            if (faqElement) {
                faqElement.scrollIntoView({ behavior: 'smooth', block: 'center' });
                
                setTimeout(function() {
                    const button = faqElement.querySelector('.faq-question');
                    button.setAttribute('aria-expanded', 'true');
                    faqElement.classList.add('is-active');
                }, 500);
            } else {
                console.log('Вопрос не найден:', faqId);
            }
        });
        
        // Визуальный эффект
        item.addEventListener('mouseenter', function() {
            this.style.borderColor = '#86d3d4';
            this.style.transform = 'translateY(-2px)';
        });
        
        item.addEventListener('mouseleave', function() {
            this.style.borderColor = '';
            this.style.transform = '';
        });
    });
    
    console.log('Популярные вопросы инициализированы');
}