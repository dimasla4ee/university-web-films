/**
 * Прогрессивное улучшение интерфейса. Вся логика проверки дублируется на сервере:
 * этот файл можно отключить — приложение останется работоспособным.
 */
document.addEventListener('DOMContentLoaded', function () {
    // Подтверждение удаления комментария (удобство, а не защита).
    document.querySelectorAll('form[action*="/delete"]').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            if (!window.confirm('Удалить комментарий?')) {
                event.preventDefault();
            }
        });
    });

    // Счётчик символов в форме комментария.
    var textarea = document.querySelector('.comment-form textarea');
    if (textarea) {
        var counter = document.createElement('small');
        counter.className = 'muted small';
        textarea.insertAdjacentElement('afterend', counter);
        var update = function () {
            counter.textContent = textarea.value.length + ' / 2000';
        };
        textarea.addEventListener('input', update);
        update();
    }
});
