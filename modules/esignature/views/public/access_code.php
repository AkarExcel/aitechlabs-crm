<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<div class="col-md-6 col-md-offset-3 tw-mt-8">
  <div class="panel_s">
    <div class="panel-body">
      <h4 class="bold"><?= e($document->title); ?></h4>
      <p class="text-muted"><?= _l('esignature_access_code_prompt'); ?> (<strong><?= e($signer->email); ?></strong>).</p>

      <?php if ($attempts > 0) { ?>
        <div class="alert alert-warning">Failed attempts: <?= (int) $attempts; ?> / 5</div>
      <?php } ?>

      <?= form_open(site_url('esignature/sign/' . $rawToken . '/verify-code')); ?>
      <div class="form-group">
        <label for="access_code">6-Digit Access Code</label>
        <input type="text" name="access_code" id="access_code" class="form-control input-lg text-center" maxlength="10" autocomplete="one-time-code" required autofocus>
      </div>
      <button type="submit" class="btn btn-primary btn-block"><?= _l('esignature_verify_access_code'); ?></button>
      <?= form_close(); ?>

      <hr />
      <?= form_open(site_url('esignature/sign/' . $rawToken . '/send-code')); ?>
      <button type="submit" class="btn btn-default btn-block">
        <i class="fa-regular fa-envelope"></i> <?= $codeSent ? 'Resend Access Code' : _l('esignature_send_access_code'); ?>
      </button>
      <?= form_close(); ?>
    </div>
  </div>
</div>
