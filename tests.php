<!DOCTYPE html>
<html lang="ru">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Новым сотрудникам | База знаний</title>
    <?php include 'head_end.php'; ?>
    <style>
        /* === СТИЛИ ДЛЯ ПЕРСОНАЖА (фиксированный) === */
        .character-wrapper {
            position: fixed;
            bottom: 100px;
            right: 40px;
            width: 180px;
            height: 280px;
            z-index: 999;
            transition: opacity 0.3s ease;
        }

        .character-wrapper .layer {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            object-fit: contain;
            pointer-events: none;
            transition: none;
        }

        .layer-body {
            z-index: 1;
        }

        .layer-shirt {
            z-index: 2;
        }

        .layer-tie {
            z-index: 3;
        }

        .layer-jacket {
            z-index: 4;
        }

        .layer-hat {
            z-index: 5;
        }

        /* Прогресс-бар под персонажем */
        .character-progress {
            position: fixed;
            bottom: 60px;
            right: 60px;
            width: 140px;
            z-index: 1000;
            background: rgba(20, 20, 32, 0.8);
            border-radius: 12px;
            padding: 12px 16px;
            backdrop-filter: blur(8px);
            border: 1px solid rgba(155, 107, 195, 0.15);
        }

        .character-progress .bar {
            width: 100%;
            height: 4px;
            background: rgba(255, 255, 255, 0.08);
            border-radius: 4px;
            overflow: hidden;
            margin-top: 4px;
        }

        .character-progress .bar .fill {
            height: 100%;
            width: 0%;
            background: linear-gradient(90deg, #9B6BC3, #C9A0E6);
            border-radius: 4px;
            transition: width 0.1s;
        }

        .character-progress .label {
            font-size: 0.6rem;
            color: #8a8a9e;
            text-align: center;
            display: block;
        }

        .character-hint {
            display: none;
        }

        /* === ШАГИ === */
        .steps-grid {
            display: flex;
            flex-direction: column;
            gap: 16px;
            max-width: 900px;
            margin: 0 auto;
            padding-bottom: 60px;
        }

        .step-item {
            background: rgba(20, 20, 32, 0.6);
            border: 1px solid rgba(155, 107, 195, 0.15);
            border-radius: 20px;
            padding: 24px;
            transition: all 0.25s ease;
        }

        .step-item:hover {
            border-color: rgba(155, 107, 195, 0.4);
            background: rgba(25, 25, 40, 0.8);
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
            background: rgba(155, 107, 195, 0.15);
            border-radius: 40px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            color: #B088D9;
            flex-shrink: 0;
        }

        .step-title {
            font-size: 1.15rem;
            font-weight: 600;
            color: #fff;
        }

        .step-desc {
            color: #9a9ab0;
            font-size: 0.9rem;
            line-height: 1.5;
            padding-left: 56px;
        }

        .step-desc a {
            color: #B088D9;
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
                right: 24px;
                width: 100px;
                padding: 8px 12px;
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
    
    <?php include 'header.php'; ?>

    <main>
        <div class="container">
            <div class="hero">
                <div class="hero-tag"><i class="fas fa-user-graduate"></i> новым сотрудникам</div>
                <h1 class="hero-title">9 шагов <span class="hero-accent">для старта</span></h1>
                <p class="hero-desc">Пошаговые инструкции при поступлении на работу</p>
            </div>

            <!-- Персонаж (фиксированный, всегда на экране) -->
            <div class="character-wrapper" id="characterContainer">
                <img src="/img/body.png" class="layer layer-body" id="charBody" alt="Тело">
                <img src="/img/shirt.png" class="layer layer-shirt" id="charShirt" alt="Рубашка">
                <img src="/img/tie.png" class="layer layer-tie" id="charTie" alt="Галстук">
                <img src="/img/jacket.png" class="layer layer-jacket" id="charJacket" alt="Пиджак">
                <img src="/img/hat.png" class="layer layer-hat" id="charHat" alt="Шапка">
            </div>

            <!-- Прогресс-бар -->
            <div class="character-progress" id="progressContainer">
                <span class="label" id="progressLabel">🧑‍💼 Полная форма</span>
                <div class="bar">
                    <div class="fill" id="progressFill"></div>
                </div>
            </div>

            <!-- Шаги -->
            <div class="steps-grid" id="stepsGrid">
                <div class="step-item" data-step="1">
                    <div class="step-header">
                        <div class="step-number">1</div>
                        <div class="step-title">Инструктаж по технике безопасности</div>
                    </div>
                    <div class="step-desc">Пройти вводный инструктаж по технике безопасности в 717 кабинете у Мотковой
                        Лидии Николаевны.</div>
                </div>
                <div class="step-item" data-step="2">
                    <div class="step-header">
                        <div class="step-number">2</div>
                        <div class="step-title">Инструктаж по ГО и ЧС</div>
                    </div>
                    <div class="step-desc">Пройти вводный <a href="files/ЧС2026.pdf" download>инструктаж</a> по ГО и ЧС
                        в 711 кабинете у Бибик Алексея Николаевича.</div>
                </div>
                <div class="step-item" data-step="3">
                    <div class="step-header">
                        <div class="step-number">3</div>
                        <div class="step-title">Инструктаж по информационной безопасности</div>
                    </div>
                    <div class="step-desc">Пройти <a href="files/vvodni.pptx" download>вводный инструктаж</a> по
                        информационной безопасности в 615 кабинете у Ростовцева Максима Юрьевича.</div>
                </div>
                <div class="step-item" data-step="4">
                    <div class="step-header">
                        <div class="step-number">4</div>
                        <div class="step-title">Получение пароля</div>
                    </div>
                    <div class="step-desc">Пароль для входа в систему выдается в 615 кабинете. Пароль также подходит для
                        электронной почты. Имя доменной учетной записи совпадает с фамилией.</div>
                </div>
                <div class="step-item" data-step="5">
                    <div class="step-header">
                        <div class="step-number">5</div>
                        <div class="step-title">Заявление на получение зарплаты</div>
                    </div>
                    <div class="step-desc">Необходимо заполнить заявление и отнести его в кабинет 713.</div>
                </div>
                <div class="step-item" data-step="6">
                    <div class="step-header">
                        <div class="step-number">6</div>
                        <div class="step-title">Присоединение к организации</div>
                    </div>
                    <div class="step-desc">На электронную почту поступит письмо с предложением присоединиться к
                        организации. Необходимо перейти по ссылке и подтвердить.</div>
                </div>
                <div class="step-item" data-step="7">
                    <div class="step-header">
                        <div class="step-number">7</div>
                        <div class="step-title">Телефонный справочник</div>
                    </div>
                    <div class="step-desc">Позвонить со старого телефона по номеру 1001, узнать свой номер телефона и
                        написать его и кабинет на почту <strong>press-slujba@krasnadzor.ru</strong></div>
                </div>
                <div class="step-item" data-step="8">
                    <div class="step-header">
                        <div class="step-number">8</div>
                        <div class="step-title">Заявки на доступ к системам</div>
                    </div>
                    <div class="step-desc">Подать заявки через <a href="http://helptest.krasnadzor.ru/">журнал
                            заявок</a> на доступ к ГИС ЖКХ, ЕРП, ПОС, Енисей СЭД, Среда, Гарант.</div>
                </div>
                <div class="step-item" data-step="9">
                    <div class="step-header">
                        <div class="step-number">9</div>
                        <div class="step-title">Получение электронной подписи</div>
                    </div>
                    <div class="step-desc">Получить токен в 608 кабинете у Тепловой Ирины Георгиевны. Зарегистрировать
                        токен в 615 кабинете. Подать запрос и получить ЭП согласно <a href="files/EP.docx"
                            download>инструкции</a>.</div>
                </div>
            </div>
        </div>
    </main>

    <footer class="footer">
        <div class="container">
            <div class="footer-grid">
                <div>
                    <h4>Контакты</h4>
                    <p><i class="fas fa-phone"></i> +7 (495) 123-45-67</p>
                    <p><i class="fas fa-envelope"></i> rostovcev-my@krasnadzor.ru</p>
                    <p><i class="fas fa-map-marker-alt"></i> г. Красноярск, ул. Парижской коммуны 33</p>
                </div>
                <div>
                    <h4>Режим работы</h4>
                    <p><i class="fas fa-calendar-day"></i> Пн-Пт: 9:00–18:00</p>
                    <p><i class="fas fa-calendar-week"></i> Сб-Вс: выходные</p>
                </div>
                <div>
                    <h4>Навигация</h4>
                    <p><a href="/"><i class="fas fa-home"></i> Главная</a></p>
                </div>
            </div>
            <div class="footer-copyright">
                © 2025 Служба строительного надзора и жилищного контроля
            </div>
        </div>
    </footer>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const charHat = document.getElementById('charHat');
            const charJacket = document.getElementById('charJacket');
            const charTie = document.getElementById('charTie');
            const charShirt = document.getElementById('charShirt');
            const progressFill = document.getElementById('progressFill');
            const progressLabel = document.getElementById('progressLabel');

            function updateCharacter() {
                // Считаем прогресс в зависимости от того, насколько далеко прокрутили страницу
                const scrollTop = window.scrollY;
                const windowHeight = window.innerHeight;
                const docHeight = document.documentElement.scrollHeight - windowHeight;

                // Прогресс от 0 до 1 (скролл всей страницы)
                const progress = Math.min(1, scrollTop / (docHeight * 1.3));

                // Прогресс для слоёв
                const p = Math.min(1, progress * 1.2);

                // Обновляем прогресс-бар
                progressFill.style.width = `${Math.min(100, p * 100)}%`;

                // Шапка (исчезает первой: 0–25%)
                const hatOpacity = Math.max(0, 1 - p * 4);
                charHat.style.opacity = hatOpacity;
                charHat.style.transform = `translateY(-${p * 80}px)`;

                // Пиджак (15–45%)
                const jacketP = Math.max(0, (p - 0.15) * 3.3);
                const jacketOpacity = Math.max(0, 1 - jacketP);
                charJacket.style.opacity = jacketOpacity;
                charJacket.style.transform = `translateX(${jacketP * 60}px)`;

                // Галстук (35–65%)
                const tieP = Math.max(0, (p - 0.35) * 3.3);
                const tieOpacity = Math.max(0, 1 - tieP);
                charTie.style.opacity = tieOpacity;
                charTie.style.transform = `translateX(-${tieP * 50}px)`;

                // Рубашка (55–85%)
                const shirtP = Math.max(0, (p - 0.55) * 3.3);
                const shirtOpacity = Math.max(0, 1 - shirtP);
                charShirt.style.opacity = shirtOpacity;
                charShirt.style.transform = `translateY(${shirtP * 40}px)`;

                // Подпись
                let label = ' Полная форма';
                if (p > 0.85) label = ' Остался только корпус';
                else if (p > 0.65) label = ' Галстук улетел';
                else if (p > 0.45) label = ' Пиджак снят';
                else if (p > 0.25) label = ' Шапка улетела';
                progressLabel.textContent = label;
            }

            let ticking = false;
            window.addEventListener('scroll', function () {
                if (!ticking) {
                    window.requestAnimationFrame(function () {
                        updateCharacter();
                        ticking = false;
                    });
                    ticking = true;
                }
            });

            window.addEventListener('resize', updateCharacter);
            updateCharacter();
        });
    </script>

</body>

</html>