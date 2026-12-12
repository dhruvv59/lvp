<?php
require_once dirname(__DIR__) . '/config.php';
cbCheckLogin();

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="products_export_' . date('Y-m-d') . '.csv"');

$output = fopen('php://output', 'w');
fputcsv($output, ['Name', 'Price', 'Frequency']);

try {
    $rows = $cbPdo->query("SELECT name, price, frequency FROM chatbot_products ORDER BY name ASC")->fetchAll();
    foreach ($rows as $r) {
        fputcsv($output, [
            $r['name'],
            $r['price'],
            $r['frequency']
        ]);
    }
} catch (Throwable $e) {
    fputcsv($output, ['Error generating export', $e->getMessage()]);
}
fclose($output);
