<?php
/*
 * «Новым сотрудникам» — 9 шагов для старта (v71.10).
 *
 * Шаги задаются массивом $STEPS ниже. Чтобы добавить, изменить или удалить
 * шаг, достаточно поправить массив — вёрстку править не нужно: страница сама
 * перенумерует шаги, пересчитает «N из M» и меняет сцену персонажа.
 *
 * В 'desc' разрешён HTML (ссылки, <strong> и т.п.). Картинки персонажа
 * (сцены) задаются в JS-конфиге CHAR_SCENES ниже в файле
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
        /* === Раскладка: слева шаги, справа персонаж === */
        .page-layout {
            display: grid;
            grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
            gap: 24px;
            /* align-items: stretch — правая колонка тянется по высоте левой,
               а прилипающий блок внутри держится на экране фиксированной высоты. */
            align-items: stretch;
            grid-template-areas: "steps panel";
        }

        .col-steps { grid-area: steps; min-width: 0; }

        .character-panel {
            grid-area: panel;
        }

        /* Прилипающий блок: ровно видимая высота (шапка портала ~93px, sticky top:0).
           Едет вместе со страницей, но НЕ уезжает за экран, пока колонка шагов
           длиннее него. Персонаж всегда виден целиком, прогресс всегда внизу. */
        .panel-sticky {
            position: sticky;
            top: 96px;
            height: calc(100vh - 104px);
            display: flex;
            flex-direction: column;
            min-height: 0;
        }

        /* Сцена: одна картинка этапа. Занимает всё место над прогрессом внутри
           прилипающего блока; картинка вписывается целиком (object-fit: contain)
           и прижата к низу — персонаж всегда виден полностью при любой высоте экрана. */
        .character-stage {
            position: relative;
            width: 100%;
            flex: 1 1 auto;
            min-height: 0;
            border-radius: 14px;
            overflow: hidden;
            background: transparent;
        }

        .character-stage .scene-layer {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            object-fit: contain;
            object-position: center bottom;
            pointer-events: none;
            opacity: 0;
            transition: opacity .45s ease;
        }

        .character-stage .scene-layer.on {
            opacity: 1;
        }

        /* === Панель прогресса (внутри character-panel) === */
        /* Обычный поток страницы: без position: sticky/fixed.
           Идёт сразу под сценой и листается вместе со страницей. */
        .character-progress { margin-top: 18px; }

        .character-progress .label {
            font-size: .78rem;
            color: var(--text-muted);
            text-align: center;
            display: block;
            margin-bottom: 6px;
        }

        .character-progress .bar {
            width: 100%;
            height: 6px;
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
            margin-top: 10px;
            width: 100%;
            padding: 8px 10px;
            font-size: .8rem;
            background: var(--bg-input);
            color: var(--text-muted);
            border: 1px solid var(--accent-border);
            border-radius: 8px;
            cursor: pointer;
            font-family: inherit;
            transition: background .2s ease, color .2s ease;
        }

        .character-progress .char-reset:hover {
            background: var(--bg-hover);
            color: var(--text-body);
        }

        /* Финальная отметка при полном прогрессе */
        .character-progress.complete .label {
            color: var(--color-success);
        }

        /* === Шаги (НЕ МЕНЯЕМ) === */
        .steps-grid {
            display: flex;
            flex-direction: column;
            gap: 16px;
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

        @media (max-width: 1024px) {
            .page-layout {
                grid-template-columns: 1fr;
                grid-template-areas: "panel" "steps";
            }

            .character-panel {
                max-width: 420px;
                margin: 0 auto 24px;
            }

            .panel-sticky {
                position: static;
                height: auto;
            }

            /* На мобильных сцена ~50vh, персонаж целиком виден. */
            .character-stage {
                height: 50vh;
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

            <div class="page-layout">
                <div class="col-steps">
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

                <!-- Персонаж: сцены подставляются из JS-конфига по прогрессу -->
                <aside class="character-panel">
                    <div class="panel-sticky">
                    <div class="character-stage" id="characterContainer"></div>
                    <div class="character-progress" id="progressContainer">
                        <span class="label" id="progressLabel">Готово: 0 из <?= $STEPS_TOTAL ?></span>
                        <div class="bar">
                            <div class="fill" id="progressFill"></div>
                        </div>
                        <button type="button" class="char-reset" id="charReset">Сбросить прогресс</button>
                    </div>
                    </div>
                </aside>
            </div>
        </div>
    </main>

    <script>
        // ES5: одевание персонажа по прогрессу шагов.
        (function () {
            var STORAGE_KEY = 'baza1.onboarding.v1';
            var STEPS_TOTAL = <?= (int)$STEPS_TOTAL ?>;

            /*
             * СЦЕНЫ ПЕРСОНАЖА.
             * Видна одна картинка — этап, соответствующий прогрессу.
             * Картинка выбирается как последний этап, у которого
             * afterSteps <= число отмеченных шагов.
             *
             * Как добавить или поменять сцену:
             * 1) положи файл в /img/onboarding/ (пропорция 4:5, прозрачный фон);
             * 2) допиши/поменяй строку в массиве ниже. Порядок в массиве = порядок этапов.
             *    afterSteps: 0 — базовая сцена, видна всегда;
             *    afterSteps: 9 — финальная (показывается, когда отмечены все шаги).
             * Количество сцен не обязано совпадать с числом шагов — прогресс
             * «N из M» считается по массиву шагов, сцена подбирается по порогу.
             */
            var CHAR_SCENES = [
                { img: '/img/onboarding/01-base.png',     afterSteps: 0 },
                { img: '/img/onboarding/02-boots.png',    afterSteps: 1 },
                { img: '/img/onboarding/03-robe.png',     afterSteps: 2 },
                { img: '/img/onboarding/04-helmet.png',   afterSteps: 3 },
                { img: '/img/onboarding/05-tools.png',    afterSteps: 4 },
                { img: '/img/onboarding/06-desk.png',     afterSteps: 5 },
                { img: '/img/onboarding/07-phone.png',    afterSteps: 6 },
                { img: '/img/onboarding/08-computer.png', afterSteps: 7 },
                { img: '/img/onboarding/09-done.png',     afterSteps: 9 }
            ];

            var wrapper = document.getElementById('characterContainer');
            var fill = document.getElementById('progressFill');
            var label = document.getElementById('progressLabel');
            var resetBtn = document.getElementById('charReset');

            // создаём сцены из конфига
            var scenes = [];
            for (var i = 0; i < CHAR_SCENES.length; i++) {
                var img = document.createElement('img');
                img.src = CHAR_SCENES[i].img;
                img.alt = '';
                img.className = 'scene-layer';
                img.id = 'charScene' + i;
                wrapper.appendChild(img);
                scenes.push(img);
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

                var current = CHAR_SCENES[0];
                for (var i = 0; i < CHAR_SCENES.length; i++) {
                    if (CHAR_SCENES[i].afterSteps <= n) { current = CHAR_SCENES[i]; }
                }
                for (var k2 = 0; k2 < CHAR_SCENES.length; k2++) {
                    scenes[k2].className = 'scene-layer' + (CHAR_SCENES[k2] === current ? ' on' : '');
                }
                document.getElementById('progressContainer').className = 'character-progress' + (n >= STEPS_TOTAL ? ' complete' : '');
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
