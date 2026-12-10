<?php
/** Site-wide banner for flash messages on normal pages (e.g. "You are now logged in"). */
foreach (flash_get() as $__m): ?>
    <div class="site-flash site-flash-<?= e($__m['type']) ?>" role="status"><?= e($__m['message']) ?></div>
<?php endforeach; ?>
