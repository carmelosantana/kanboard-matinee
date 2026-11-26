<div class="page-header">
    <?= $this->matineeKit->breadcrumbs([
        ['label' => t('Media'), 'href' => ['MatineeBrowseController', 'index', 'plugin' => 'Matinee']],
        ['label' => $page['server']['name'], 'href' => ['MatineeBrowseController', 'server', 'plugin' => 'Matinee', 'server_id' => $page['server']['id']]],
        ['label' => $page['title']],
    ]) ?>
</div>

<?php // The stage's content is trusted HTML: every value in it below is escaped or a url->href(). ?>
<?php ob_start() ?>
    <h2 data-float-controls><?= $this->text->e($page['title']) ?></h2>
    <?php if ($page['subtitle'] !== ''): ?>
    <p data-float-controls><?= $this->text->e($page['subtitle']) ?></p>
    <?php endif ?>

    <?php if ($page['kind'] === 'audio'): ?>
    <audio controls preload="metadata" class="matinee-player" data-matinee-kind="audio"
           src="<?= $this->url->href('MatineePlayController', 'media', ['plugin' => 'Matinee', 'ref' => $page['mediaRef']]) ?>"
           data-matinee-keepalive="<?= $this->url->href('MatineePlayController', 'keepalive', ['plugin' => 'Matinee']) ?>"
           data-matinee-csrf="<?= $this->text->e($csrf) ?>"
           data-matinee-error="<?= $this->text->e(t('This item could not be played.')) ?>"></audio>
    <?php else: ?>
    <video controls playsinline class="matinee-player" data-matinee-kind="hls"
           data-matinee-src="<?= $this->url->href('MatineePlayController', 'hlsStart', ['plugin' => 'Matinee', 'ref' => $page['hlsRef'], 'session' => $page['session']]) ?>"
           data-matinee-stop="<?= $this->url->href('MatineePlayController', 'hlsStop', ['plugin' => 'Matinee']) ?>"
           data-matinee-ping="<?= $this->url->href('MatineePlayController', 'hlsPing', ['plugin' => 'Matinee']) ?>"
           data-matinee-keepalive="<?= $this->url->href('MatineePlayController', 'keepalive', ['plugin' => 'Matinee']) ?>"
           data-matinee-session="<?= $this->text->e($page['session']) ?>"
           data-matinee-csrf="<?= $this->text->e($csrf) ?>"
           data-matinee-error="<?= $this->text->e(t('This item could not be played.')) ?>"
           data-matinee-unsupported="<?= $this->text->e(t('Your browser cannot play this video.')) ?>"></video>
    <?php endif ?>
    <p class="matinee-player-message<?= $this->matineeKit->kit() ? '' : ' alert alert-error' ?>" data-slot="callout" data-tone="error" role="alert" hidden></p>
<?= $this->matineeKit->stage((string) ob_get_clean()) ?>
