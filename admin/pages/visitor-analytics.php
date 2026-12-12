<?php
// Keep analytics in its dedicated module while supporting index.php?page routing.
$qs = $_GET;
unset($qs['page']);
$target = 'visitor-analytics.php';
if (!empty($qs)) {
    $target .= '?' . http_build_query($qs);
}
?>
<script>
window.location.replace(<?= json_encode($target, JSON_UNESCAPED_SLASHES) ?>);
</script>
<noscript>
    <meta http-equiv="refresh" content="0;url=<?= htmlspecialchars($target, ENT_QUOTES, 'UTF-8') ?>">
    <p>Redirecting... <a href="<?= htmlspecialchars($target, ENT_QUOTES, 'UTF-8') ?>">Click here if not redirected.</a></p>
</noscript>
