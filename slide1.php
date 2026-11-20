<?php /* Заглушка: раздел переехал в /page/kadry/ */ ?>
<!DOCTYPE html>
<html lang="ru">
<head><meta charset="UTF-8"><title>Перенаправление…</title>
<script>
(function () {
  var map = {
    spor: '/page/kadry/spor/',
    konflikt: '/page/kadry/konflikt/',
    kadry: '/page/kadry/zayavleniya/'
  };
  var h = location.hash.replace('#', '');
  location.replace(map[h] || '/page/kadry/');
})();
</script>
<noscript><meta http-equiv="refresh" content="0;url=/page/kadry/"></noscript>
</head>
<body><p>Раздел переехал: <a href="/page/kadry/">/page/kadry/</a></p></body>
</html>
