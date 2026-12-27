<?php
/**
 * Shared error page. Variables:
 * @var int    $code     HTTP status code.
 * @var string $message  Human-readable message.
 */
?>
<section class="error-page">
    <h1><?= e($code) ?></h1>
    <p><?= e($message) ?></p>
    <p><a href="<?= e(url('/')) ?>">Back to home</a></p>
</section>
