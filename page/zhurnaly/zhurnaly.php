<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Журналы заявок | База знаний</title>
    <?php include __DIR__ . '/../../head_end.php'; ?>
</head>
<body>

    <div class="noise"></div>
    <div class="glow-orb orb-1"></div>
    <div class="glow-orb orb-2"></div>
    
    <?php include __DIR__ . '/../../header.php'; ?>

    <main>
        <div class="container">
            <div class="hero">
                <div class="hero-tag">
                    <i class="fas fa-book"></i> журналы заявок
                </div>
                <h1 class="hero-title">
                    Журналы <span class="hero-accent">заявок</span>
                </h1>
                <p class="hero-desc">
                    Для фиксации важной информации
                </p>
            </div>

            <div class="cards-grid journals-grid">
                <a href="zhurnaly-zayavok-na-transport.php" class="card journal-card">
                    <div class="card-icon"><i class="fas fa-truck"></i></div>
                    <h3>Автотранспорт</h3>
                    <p>Заявки на использование служебного транспорта</p>
                    <div class="card-footer">
                        <span class="card-badge">транспорт</span>
                        <span class="card-arrow"><i class="fas fa-arrow-right"></i></span>
                    </div>
                </a>

                <a href="zhurnal-otsutstviya.php" class="card journal-card">
                    <div class="card-icon"><i class="fas fa-user-clock"></i></div>
                    <h3>Журнал отсутствия</h3>
                    <p>Учёт отсутствия сотрудников на рабочем месте</p>
                    <div class="card-footer">
                        <span class="card-badge">отсутствие</span>
                        <span class="card-arrow"><i class="fas fa-arrow-right"></i></span>
                    </div>
                </a>

                <a href="kabinet-716.php" class="card journal-card">
                    <div class="card-icon"><i class="fas fa-calendar-alt"></i></div>
                    <h3>716 кабинет</h3>
                    <p>Бронирование кабинета для совещаний</p>
                    <div class="card-footer">
                        <span class="card-badge">календарь</span>
                        <span class="card-arrow"><i class="fas fa-arrow-right"></i></span>
                    </div>
                </a>

                <a href="http://helptest.krasnadzor.ru/" class="card journal-card">
                    <div class="card-icon"><i class="fas fa-laptop-code"></i></div>
                    <h3>Техническое обслуживание</h3>
                    <p>Заявки в ИТ-отдел</p>
                    <div class="card-footer">
                        <span class="card-badge">ИТ</span>
                        <span class="card-arrow"><i class="fas fa-arrow-right"></i></span>
                    </div>
                </a>
            </div>
        </div>
    </main>

   <?php include __DIR__ . '/../../footer.php'; ?>

</body>
</html>
