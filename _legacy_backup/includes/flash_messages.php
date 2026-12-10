<?php
/** Renders pending flash messages inside the auth card (above the form fields). */
$__flash = flash_get();
?>
<div class="messages" aria-live="polite">
<?php
$errors = array_values(array_filter($__flash, fn($m) => $m['type'] === 'error'));
$others = array_values(array_filter($__flash, fn($m) => $m['type'] !== 'error'));
foreach ($others as $m): ?>
    <div class="alert alert-<?= e($m['type']) ?>" role="status"><?= e($m['message']) ?></div>
<?php endforeach;
if (count($errors) === 1): ?>
    <div class="alert alert-error" role="alert"><?= e($errors[0]['message']) ?></div>
<?php elseif (count($errors) > 1): ?>
    <div class="alert alert-error" role="alert">
        <strong>Please fix the following:</strong>
        <ul><?php foreach ($errors as $m): ?><li><?= e($m['message']) ?></li><?php endforeach; ?></ul>
    </div>
<?php endif; ?>
</div>
