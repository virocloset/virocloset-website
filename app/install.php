<?php
// Creates the tables and fills in the starting products, categories and delivery fees.
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';

function vc_install(PDO $db): void
{
    foreach (array_filter(array_map('trim', explode(';', file_get_contents(__DIR__ . '/schema.sql')))) as $sql) {
        $db->exec($sql);
    }
    if ((int) $db->query('SELECT COUNT(*) FROM products')->fetchColumn() > 0) return;
    $seed = json_decode(file_get_contents(__DIR__ . '/seed.json'), true);
    $ins = $db->prepare('INSERT INTO products (id, data, price, active, sort) VALUES (?, ?, ?, 1, ?)');
    foreach ($seed['products'] as $p) {
        $id = $p['id'];
        $price = (int) $p['p'];
        $sort = (int) ($p['sort'] ?? 0);
        unset($p['id'], $p['p'], $p['sort']);
        $ins->execute([$id, json_encode($p, JSON_UNESCAPED_UNICODE), $price, $sort]);
    }
    $set = $db->prepare('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)');
    $set->execute(['categories', json_encode($seed['cats'], JSON_UNESCAPED_UNICODE)]);
    $set->execute(['zones', json_encode($seed['zones'], JSON_UNESCAPED_UNICODE)]);
}
