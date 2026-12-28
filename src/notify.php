<?php
/**
 * Общий компонент уведомлений в шапке (v80).
 *
 * Единственная точка вызова из header.php — notify_items(). Разделы добавляют
 * свои пункты, НЕ правя header.php:
 *  - ленивый провайдер: файл src/notify-providers/<id>.php, который просто
 *    возвращает массив пунктов (require отдаёт return);
 *  - программный: notify_register('<id>', function () { return [...]; }).
 *
 * Формат пункта: ['id','label','url','icon','count','hint'].
 * count>0 учитывается в бейдже колокольчика; пункты с count=0 — только в список.
 * Ошибка одного провайдера не роняет шапку (тихий fallback + error_log).
 */

function notify_register(string $id, callable $provider): void
{
    $GLOBALS['__notify_providers'][$id] = $provider;
}

function notify_items(): array
{
    static $cache = null;
    if (is_array($cache)) { return $cache; }

    $items = [];

    $prog = (isset($GLOBALS['__notify_providers']) && is_array($GLOBALS['__notify_providers']))
        ? $GLOBALS['__notify_providers'] : [];
    foreach ($prog as $id => $p) {
        try {
            $r = call_user_func($p);
            if (is_array($r)) { $items = array_merge($items, $r); }
        } catch (Throwable $e) {
            error_log('[notify] provider ' . $id . ': ' . $e->getMessage());
        }
    }

    $files = glob(__DIR__ . '/notify-providers/*.php');
    if (is_array($files)) {
        foreach ($files as $f) {
            $id = basename($f, '.php');
            try {
                $r = require $f;
                if (is_array($r)) { $items = array_merge($items, $r); }
            } catch (Throwable $e) {
                error_log('[notify] provider ' . $id . ': ' . $e->getMessage());
            }
        }
    }

    $seen = array();
    $out = array();
    foreach ($items as $it) {
        if (!is_array($it)) { continue; }
        $id = (string)(isset($it['id']) ? $it['id'] : '');
        if ($id === '' || isset($seen[$id])) { continue; }
        $seen[$id] = true;
        $out[] = array(
            'id' => $id,
            'label' => (string)(isset($it['label']) ? $it['label'] : ''),
            'url' => (string)(isset($it['url']) ? $it['url'] : ''),
            'icon' => (string)(isset($it['icon']) ? $it['icon'] : 'fa-bell'),
            'count' => (int)(isset($it['count']) ? $it['count'] : 0),
            'hint' => (string)(isset($it['hint']) ? $it['hint'] : ''),
        );
    }

    $cache = $out;
    return $cache;
}
