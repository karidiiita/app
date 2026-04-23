document.addEventListener('DOMContentLoaded', () => {
    // Управление модальными окнами
    document.addEventListener('click', (e) => {
        const openBtn = e.target.closest('[data-open-modal]');
        if (openBtn) {
            const modalId = openBtn.dataset.openModal;
            document.getElementById(modalId)?.classList.add('is-active');
        }

        const closeBtn = e.target.closest('[data-close-modal]');
        const overlay = e.target.classList.contains('modal-overlay');
        
        if (closeBtn || overlay) {
            document.querySelectorAll('.modal-overlay').forEach(m => m.classList.remove('is-active'));
        }
    });

    // Предпросмотр картинки аватара перед загрузкой
    const avatarInput = document.getElementById('avatarInput');
    if (avatarInput) {
        avatarInput.addEventListener('change', function(e) {
            const file = e.target.files[0];
            if (file) {
                const reader = new FileReader();
                reader.onload = function(event) {
                    const preview = document.getElementById('avatarPreview');
                    const placeholder = document.getElementById('avatarPreviewContainer');
                    
                    if (preview) {
                        preview.src = event.target.result;
                        preview.style.display = 'block'; 
                    }
                    if (placeholder) {
                        placeholder.style.display = 'none'; 
                    }
                }
                reader.readAsDataURL(file);
            }
        });
    }
});