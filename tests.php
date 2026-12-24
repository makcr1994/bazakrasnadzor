<?php
/*
 * v71: корневой дубль страницы «новым сотрудникам» закрыт редиректом.
 * Живая страница теперь /page/novym-sotrudnikam/ (персонаж + шаги с чекбоксами).
 */
header('Location: /page/novym-sotrudnikam/', true, 301);
exit;
