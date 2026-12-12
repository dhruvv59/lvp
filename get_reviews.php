<?php
require_once 'admin/config.php';

header('Content-Type: application/json');

function time_elapsed_string($datetime, $full = false) {
    if (empty($datetime)) return "Recently";
    
    $now = new DateTime;
    $ago = new DateTime($datetime);
    $diff = $now->diff($ago);

    $diff->w = floor($diff->d / 7);
    $diff->d -= $diff->w * 7;

    $string = array(
        'y' => 'year',
        'm' => 'month',
        'w' => 'week',
        'd' => 'day',
        'h' => 'hour',
        'i' => 'minute',
        's' => 'second',
    );
    foreach ($string as $k => &$v) {
        if ($diff->$k) {
            $v = $diff->$k . ' ' . $v . ($diff->$k > 1 ? 's' : '');
        } else {
            unset($string[$k]);
        }
    }

    if (!$full) $string = array_slice($string, 0, 1);
    return $string ? implode(', ', $string) . ' ago' : 'just now';
}

try {
    $stmt = $pdo->query("SELECT * FROM reviews WHERE status = 'Published' ORDER BY review_date DESC, id DESC");
    $reviews = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $data = [];
    foreach($reviews as $r) {
        $data[] = [
            'name' => $r['name'],
            'avatar_initial' => $r['avatar_initial'],
            'avatar_color' => $r['avatar_color'],
            'avatar_image' => $r['avatar_image'], // Added image path
            'review_text' => $r['review_text'],
            'stars' => (int)$r['stars'],
            'time_ago' => time_elapsed_string($r['review_date']),
            'source' => $r['source']
        ];
    }
    
    echo json_encode(['success' => true, 'reviews' => $data]);

} catch (PDOException $e) {
    echo json_encode(['success' => false, 'error' => 'Database error']);
}
?>

