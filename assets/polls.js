/* Модуль «Анонимные опросы» — клиентские помощники. Без внешних зависимостей. */
(function () {
  'use strict';
  function onReady(fn) {
    if (document.readyState !== 'loading') { fn(); } else { document.addEventListener('DOMContentLoaded', fn); }
  }

  onReady(function () {
    /* Создание опроса: добавление/удаление вариантов (макс. 12) */
    var addBtn = document.querySelector('[data-addopt]');
    if (addBtn) {
      addBtn.addEventListener('click', function () {
        var wrap = document.getElementById('poptRows');
        if (!wrap) { return; }
        var n = wrap.querySelectorAll('.prowopt').length + 1;
        if (n > 12) { return; }
        var div = document.createElement('div');
        div.className = 'prowopt';
        div.innerHTML = '<span class="pmut">' + n + '.</span>' +
          '<input type="text" name="options[]" maxlength="190" placeholder="Вариант ' + n + '">' +
          '<button type="button" class="prm" data-rm="1">✕</button>';
        wrap.appendChild(div);
      });
    }
    Array.prototype.forEach.call(document.querySelectorAll('[data-rm]'), function (b) {
      b.addEventListener('click', function () { b.parentElement.parentElement.removeChild(b.parentElement); });
    });

    /* Тип опроса: показать лимит выбора для «несколько ответов» */
    var typeSel = document.getElementById('ppollType');
    if (typeSel) {
      var maxcW = document.getElementById('pmaxcW');
      var sync = function () { maxcW.style.display = typeSel.value === 'multi' ? 'block' : 'none'; };
      typeSel.addEventListener('change', sync); sync();
    }

    /* Голосование: лимит выбора и активация кнопки */
    var voteForm = document.getElementById('pvoteForm');
    if (voteForm) {
      var max = parseInt(voteForm.getAttribute('data-max') || '0', 10);
      var submit = voteForm.querySelector('button[type=submit]');
      var refresh = function () {
        var inputs = voteForm.querySelectorAll('input[type=checkbox], input[type=radio]');
        var normalChecked = 0, anyChecked = 0;
        Array.prototype.forEach.call(inputs, function (b) {
          if (!b.checked) { return; }
          anyChecked++;
          if (b.value !== 'other') { normalChecked++; }
        });
        Array.prototype.forEach.call(inputs, function (b) {
          if (b.type === 'checkbox' && !b.checked && b.value !== 'other') {
            b.disabled = max > 0 && normalChecked >= max;
          }
        });
        if (submit) { submit.disabled = anyChecked === 0; }
      };
      voteForm.addEventListener('change', refresh);
      refresh();
    }

    /* Копирование ссылки на опрос */
    Array.prototype.forEach.call(document.querySelectorAll('[data-copy]'), function (btn) {
      btn.addEventListener('click', function () {
        var url = new URL(btn.getAttribute('data-copy'), window.location.origin).href;
        if (navigator.clipboard && navigator.clipboard.writeText) {
          navigator.clipboard.writeText(url);
        } else {
          var t = document.createElement('textarea');
          t.value = url; document.body.appendChild(t); t.select();
          try { document.execCommand('copy'); } catch (e) {}
          document.body.removeChild(t);
        }
        var old = btn.textContent;
        btn.textContent = 'Скопировано';
        setTimeout(function () { btn.textContent = old; }, 1500);
      });
    });

    /* Подтверждение опасных действий (админка) */
    Array.prototype.forEach.call(document.querySelectorAll('form[data-confirm]'), function (f) {
      f.addEventListener('submit', function (e) {
        if (!window.confirm(f.getAttribute('data-confirm'))) { e.preventDefault(); }
      });
    });
  });
})();
