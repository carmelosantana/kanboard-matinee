<div class="<?= $this->text->e($class) ?>" data-slot="callout" data-tone="<?= $this->text->e($tone) ?>" role="<?= $tone === 'error' ? 'alert' : 'status' ?>">
    <strong><?= $this->text->e($title) ?></strong>
    <?php if ($body !== ''): ?>
    <span><?= $this->text->e($body) ?></span>
    <?php endif ?>
</div>
