<?php
/*
 * «Новым сотрудникам» — 9 шагов для старта (v71).
 *
 * Шаги задаются массивом $STEPS ниже. Чтобы добавить, изменить или удалить
 * шаг, достаточно поправить массив — вёрстку править не нужно: страница сама
 * перенумерует шаги, пересчитает «N из M» и подстроит одежду персонажа.
 *
 * В 'desc' разрешён HTML (ссылки, <strong> и т.п.). Персонаж одевается по
 * прогрессу: пороги задаются в JS-конфиге DRESS_LAYERS ниже в файле
 * (комментарий с инструкцией там же).
 */

$STEPS = [
    1 => ['title' => 'Инструктаж по технике безопасности',
          'desc'  => 'Пройти вводный инструктаж по технике безопасности в 717 кабинете у Мотковой Лидии Николаевны.'],
    2 => ['title' => 'Инструктаж по ГО и ЧС',
          'desc'  => 'Пройти вводный <a href="/files/ЧС2026.pdf" download>инструктаж</a> по ГО и ЧС в 711 кабинете у Бибик Алексея Николаевича.'],
    3 => ['title' => 'Инструктаж по информационной безопасности',
          'desc'  => 'Пройти <a href="/files/vvodni.pptx" download>вводный инструктаж</a> по информационной безопасности в 615 кабинете у Ростовцева Максима Юрьевича.'],
    4 => ['title' => 'Получение пароля',
          'desc'  => 'Пароль для входа в систему выдается в 615 кабинете. Пароль также подходит для электронной почты. Имя доменной учетной записи совпадает с фамилией.'],
    5 => ['title' => 'Заявление на получение зарплаты',
          'desc'  => 'Необходимо заполнить заявление и отнести его в кабинет 713.'],
    6 => ['title' => 'Присоединение к организации',
          'desc'  => 'На электронную почту поступит письмо с предложением присоединиться к организации. Необходимо перейти по ссылке и подтвердить.'],
    7 => ['title' => 'Телефонный справочник',
          'desc'  => 'Позвонить со старого телефона по номеру 1001, узнать свой номер телефона и написать его и кабинет на почту <strong>press-slujba@krasnadzor.ru</strong>'],
    8 => ['title' => 'Заявки на доступ к системам',
          'desc'  => 'Подать заявки через <a href="http://helptest.krasnadzor.ru/">журнал заявок</a> на доступ к ГИС ЖКХ, ЕРП, ПОС, Енисей СЭД, Среда, Гарант.'],
    9 => ['title' => 'Получение электронной подписи',
          'desc'  => 'Получить токен в 608 кабинете у Тепловой Ирины Георгиевны. Зарегистрировать токен в 615 кабинете. Подать запрос и получить ЭП согласно <a href="/files/EP.docx" download>инструкции</a>.'],
];

$STEPS_TOTAL = count($STEPS);

/** Экранирование для заголовков шагов (в desc HTML разрешён намеренно). */
function nsh(?string $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="ru">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Новым сотрудникам | База знаний</title>
    <?php include __DIR__ . '/../../head_end.php'; ?>
    <style>
        /* === Персонаж: одевается по прогрессу шагов === */
        .character-wrapper {
            position: fixed;
            bottom: 100px;
            right: 40px;
            width: 180px;
            height: 280px;
            z-index: 999;
        }

        .character-wrapper .layer {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            object-fit: contain;
            pointer-events: none;
        }

        .layer-body { z-index: 1; }

        /* Слой одежды: скрыт до выполнения порога шагов */
        .char-layer {
            opacity: 0;
            transform: translateY(8px) scale(.98);
            transition: opacity .45s ease, transform .45s ease;
        }

        .char-layer.on {
            opacity: 1;
            transform: none;
        }

        /* === Панель прогресса === */
        .character-progress {
            position: fixed;
            bottom: 60px;
            right: 40px;
            width: 180px;
            z-index: 1000;
            background: var(--bg-card);
            border-radius: 12px;
            padding: 12px 14px;
            border: 1px solid var(--border-card);
            box-shadow: var(--shadow-card);
        }

        .character-progress .label {
            font-size: .7rem;
            color: var(--text-muted);
            text-align: center;
            display: block;
            margin-bottom: 4px;
        }

        .character-progress .bar {
            width: 100%;
            height: 4px;
            background: var(--bg-hover);
            border-radius: 4px;
            overflow: hidden;
        }

        .character-progress .bar .fill {
            height: 100%;
            width: 0%;
            background: linear-gradient(90deg, var(--accent), var(--accent-light));
            border-radius: 4px;
            transition: width .3s ease;
        }

        .character-progress .char-reset {
            margin-top: 8px;
            width: 100%;
            padding: 4px 8px;
            font-size: .7rem;
            background: var(--bg-input);
            color: var(--text-muted);
            border: 1px solid var(--accent-border);
            border-radius: 8px;
            cursor: pointer;
            font-family: inherit;
        }

        .character-progress .char-reset:hover {
            background: var(--bg-hover);
            color: var(--text-body);
        }

        /* === Шаги === */
        .steps-grid {
            display: flex;
            flex-direction: column;
            gap: 16px;
            max-width: 900px;
            margin: 0 auto;
            padding-bottom: 60px;
        }

        .step-item {
            background: var(--bg-card);
            border: 1px solid var(--border-card);
            border-radius: 20px;
            padding: 24px;
            transition: all .25s ease;
        }

        .step-item:hover {
            border-color: var(--accent-border-hover);
            background: var(--bg-card-hover);
        }

        .step-item.done {
            border-color: var(--color-success-border);
        }

        .step-header {
            display: flex;
            align-items: center;
            gap: 16px;
            margin-bottom: 8px;
        }

        .step-number {
            width: 40px;
            height: 40px;
            background: var(--accent-bg);
            border-radius: 40px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            color: var(--accent);
            flex-shrink: 0;
        }

        .step-item.done .step-number {
            background: var(--color-success-bg);
            color: var(--color-success);
        }

        .step-title {
            font-size: 1.15rem;
            font-weight: 600;
            color: var(--text-body);
        }

        .step-check {
            margin-left: auto;
            display: flex;
            align-items: center;
            gap: 6px;
            font-size: .82rem;
            color: var(--text-muted);
            cursor: pointer;
            user-select: none;
            white-space: nowrap;
        }

        .step-check input {
            accent-color: var(--accent);
            width: 18px;
            height: 18px;
            cursor: pointer;
        }

        .step-desc {
            color: var(--text-secondary);
            font-size: 0.9rem;
            line-height: 1.5;
            padding-left: 56px;
        }

        .step-desc a {
            color: var(--accent);
            text-decoration: none;
        }

        .step-desc a:hover {
            text-decoration: underline;
        }

        @media (max-width: 768px) {
            .character-wrapper {
                width: 120px;
                height: 180px;
                bottom: 80px;
                right: 16px;
            }

            .character-progress {
                bottom: 40px;
                right: 16px;
                width: 130px;
                padding: 8px 10px;
            }

            .step-desc {
                padding-left: 0;
            }

            .step-header {
                flex-wrap: wrap;
            }
        }
    </style>
</head>

<body>

    <div class="noise"></div>
    <div class="glow-orb orb-1"></div>
    <div class="glow-orb orb-2"></div>

    <?php include __DIR__ . '/../../header.php'; ?>

    <main>
        <div class="container">
            <div class="hero">
                <div class="hero-tag"><i class="fas fa-user-graduate"></i> новым сотрудникам</div>
                <h1 class="hero-title"><?= $STEPS_TOTAL ?> шагов <span class="hero-accent">для старта</span></h1>
                <p class="hero-desc">Пошаговые инструкции при поступлении на работу</p>
            </div>

            <!-- Персонаж: базовый слой, одежда добавляется из JS-конфига по прогрессу -->
            <div class="character-wrapper" id="characterContainer">
                <img src="/img/body.png" class="layer layer-body" alt="">
            </div>

            <!-- Прогресс -->
            <div class="character-progress" id="progressContainer">
                <span class="label" id="progressLabel">Готово: 0 из <?= $STEPS_TOTAL ?></span>
                <div class="bar">
                    <div class="fill" id="progressFill"></div>
                </div>
                <button type="button" class="char-reset" id="charReset">Сбросить прогресс</button>
            </div>

            <!-- Шаги -->
            <div class="steps-grid">
                <?php foreach ($STEPS as $n => $step): ?>
                    <div class="step-item">
                        <div class="step-header">
                            <div class="step-number"><?= (int)$n ?></div>
                            <div class="step-title"><?= nsh($step['title']) ?></div>
                            <label class="step-check">
                                <input type="checkbox" data-step="<?= (int)$n ?>">
                                Выполнено
                            </label>
                        </div>
                        <div class="step-desc"><?= $step['desc'] ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </main>

    <?php include __DIR__ . '/../../footer.php'; ?>

    <script>
        // ES5: одевание персонажа по прогрессу шагов.
        (function () {
            var STORAGE_KEY = 'baza1.onboarding.v1';
            var STEPS_TOTAL = <?= (int)$STEPS_TOTAL ?>;

            /*
             * ПОРОГИ ОДЕВАНИЯ.
             * Слой появляется, когда выполнено >= afterSteps шагов.
             * Добавить новую вещь: положи картинку-«полную версию» персонажа
             * в /img/ и допиши строку в массив ниже, например:
             *   { img: '/img/boots.png', afterSteps: 7 }
             * Слои рисуются друг поверх друга (позже в списке — выше), поэтому
             * порядок массива = порядок надевания. afterSteps: STEPS_TOTAL
             * означает «надеть на последнем шаге».
             */
            var DRESS_LAYERS = [
                { img: '/img/shirt.png',  afterSteps: 2 },
                { img: '/img/tie.png',    afterSteps: 4 },
                { img: '/img/jacket.png', afterSteps: 6 },
                { img: '/img/hat.png',    afterSteps: STEPS_TOTAL }
            ];

            var wrapper = document.getElementById('characterContainer');
            var fill = document.getElementById('progressFill');
            var label = document.getElementById('progressLabel');
            var resetBtn = document.getElementById('charReset');

            // создаём слои одежды из конфига
            var layers = [];
            for (var i = 0; i < DRESS_LAYERS.length; i++) {
                var after = DRESS_LAYERS[i].afterSteps === 'LAST' ? STEPS_TOTAL : DRESS_LAYERS[i].afterSteps;
                var img = document.createElement('img');
                img.src = DRESS_LAYERS[i].img;
                img.alt = '';
                img.className = 'layer char-layer';
                img.style.zIndex = String(2 + i);
                wrapper.appendChild(img);
                layers.push({ el: img, after: after });
            }

            // отмеченные шаги — из localStorage
            var done = {};
            try { done = JSON.parse(localStorage.getItem(STORAGE_KEY) || '{}') || {}; } catch (e) { done = {}; }

            var boxes = document.querySelectorAll('.step-check input');

            function saveDone() {
                try { localStorage.setItem(STORAGE_KEY, JSON.stringify(done)); } catch (e) { /* приватный режим */ }
            }

            function stepItem(box) {
                var el = box;
                while (el && String(el.className).indexOf('step-item') === -1) { el = el.parentNode; }
                return el;
            }

            function update() {
                var n = 0;
                for (var k in done) { if (done[k]) { n++; } }

                fill.style.width = Math.min(100, Math.round(n / STEPS_TOTAL * 100)) + '%';
                label.textContent = (n >= STEPS_TOTAL) ? 'Полная форма!' : ('Готово: ' + n + ' из ' + STEPS_TOTAL);

                for (var i = 0; i < layers.length; i++) {
                    layers[i].el.className = 'layer char-layer' + (n >= layers[i].after ? ' on' : '');
                }
            }

            function applyDone() {
                for (var j = 0; j < boxes.length; j++) {
                    var sn = String(boxes[j].getAttribute('data-step'));
                    var checked = !!done[sn];
                    boxes[j].checked = checked;
                    var item = stepItem(boxes[j]);
                    if (item) { item.className = 'step-item' + (checked ? ' done' : ''); }
                }
                update();
            }

            for (var j = 0; j < boxes.length; j++) {
                boxes[j].addEventListener('change', function () {
                    var sn = String(this.getAttribute('data-step'));
                    done[sn] = this.checked;
                    var item = stepItem(this);
                    if (item) { item.className = 'step-item' + (this.checked ? ' done' : ''); }
                    saveDone();
                    update();
                });
            }

            resetBtn.addEventListener('click', function () {
                if (!window.confirm('Сбросить прогресс шагов? Все галочки снимутся, персонаж переоденется.')) { return; }
                done = {};
                saveDone();
                applyDone();
            });

            applyDone();
        })();
    </script>

</body>

</html>
