<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<div class="col-md-8 col-md-offset-2 tw-mt-8">
  <div class="panel_s">
    <div class="panel-body text-center">
      <div class="alert alert-<?= e($type ?? 'info'); ?> tw-mb-4">
        <h4 class="bold no-margin"><?= e($heading); ?></h4>
      </div>
      <p class="tw-text-base"><?= e($message); ?></p>
      <?php if (!empty($downloadUrl)) { ?>
        <div class="tw-mt-4">
          <a href="<?= e($downloadUrl); ?>" class="btn btn-success btn-lg">
            <i class="fa-solid fa-download"></i> <?= _l('esignature_download_signed'); ?>
          </a>
        </div>
      <?php } ?>
    </div>
  </div>
</div>
