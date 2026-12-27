<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php init_head(); ?>
<div id="wrapper">
  <div class="content">
    <div class="row">
      <div class="col-md-12">
        <?php if (!empty($integrity['tampered'])) { ?>
          <div class="alert alert-danger">
            <strong><i class="fa-solid fa-triangle-exclamation"></i> <?= _l('esignature_integrity_tampered'); ?></strong>
            <?php if (!$integrity['original_ok']) { ?>
              <div>Original PDF failed SHA-256 verification (<?= $integrity['original_exists'] ? 'hash mismatch' : 'file missing'; ?>).</div>
            <?php } ?>
            <?php if ($integrity['signed_ok'] === false) { ?>
              <div>Signed PDF failed SHA-256 verification (<?= $integrity['signed_exists'] ? 'hash mismatch' : 'file missing'; ?>).</div>
            <?php } ?>
          </div>
        <?php } else { ?>
          <div class="alert alert-success">
            <i class="fa-solid fa-shield-check"></i> <?= _l('esignature_integrity_ok'); ?>
          </div>
        <?php } ?>

        <div class="panel_s">
          <div class="panel-body">
            <div class="tw-flex tw-flex-wrap tw-justify-between tw-items-center tw-gap-2 tw-mb-4">
              <div>
                <h4 class="no-margin"><?= e($document->title); ?> <?= esignature_status_badge($document->status); ?></h4>
                <small class="text-muted">
                  Original SHA-256: <code><?= e($document->original_sha256); ?></code>
                  <?php if (!empty($document->signed_sha256)) { ?>
                    &middot; Signed SHA-256: <code><?= e($document->signed_sha256); ?></code>
                  <?php } ?>
                </small>
              </div>
              <div class="tw-flex tw-flex-wrap tw-gap-2">
                <?php if ($document->status === 'draft' && staff_can('create', ESIGNATURE_MODULE_NAME)) { ?>
                  <a href="<?= admin_url('esignature/design/' . $document->id); ?>" class="btn btn-primary btn-sm">
                    <?= _l('esignature_design_fields'); ?>
                  </a>
                <?php } ?>
                <a href="<?= admin_url('esignature/download/' . $document->id . '/original'); ?>" class="btn btn-default btn-sm">
                  <i class="fa-regular fa-file-pdf"></i> <?= _l('esignature_download_original'); ?>
                </a>
                <?php if (!empty($document->signed_file)) { ?>
                  <a href="<?= admin_url('esignature/download/' . $document->id . '/signed'); ?>" class="btn btn-success btn-sm">
                    <i class="fa-solid fa-certificate"></i> <?= _l('esignature_download_signed'); ?>
                  </a>
                <?php } ?>
                <?php if (in_array($document->status, ['sent', 'in_progress'], true)) { ?>
                  <?= form_open(admin_url('esignature/cancel/' . $document->id), ['style' => 'display:inline;', 'onsubmit' => 'return confirm(' . json_encode(_l('esignature_cancel_confirm')) . ');']); ?>
                    <button type="submit" class="btn btn-danger btn-sm"><?= _l('esignature_cancel_document'); ?></button>
                  <?= form_close(); ?>
                <?php } ?>
              </div>
            </div>

            <div class="row tw-mb-4">
              <div class="col-md-3"><strong>Signing Order:</strong> <?= $document->signing_order_enabled ? 'Sequential' : 'Parallel'; ?></div>
              <div class="col-md-3"><strong>Access Code:</strong> <?= $document->require_access_code ? 'Required' : 'No'; ?></div>
              <div class="col-md-3"><strong>Expires:</strong> <?= $document->expires_at ? e(_dt($document->expires_at)) : 'Never'; ?></div>
              <div class="col-md-3"><strong>Reminders:</strong> <?= $document->reminder_interval_days ? ('Every ' . (int) $document->reminder_interval_days . ' day(s)') : 'Off'; ?></div>
            </div>

            <h5>Signers</h5>
            <div class="table-responsive">
              <table class="table table-bordered">
                <thead>
                  <tr>
                    <th>#</th>
                    <th>Signer</th>
                    <th>Status</th>
                    <th>Opened</th>
                    <th>Signed / Declined</th>
                    <th>IP / Browser</th>
                    <th>Actions</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($signers as $s) { ?>
                    <tr>
                      <td><?= (int) $s['signer_order']; ?></td>
                      <td>
                        <strong><?= e($s['name']); ?></strong><br>
                        <small class="text-muted"><?= e($s['email']); ?></small>
                      </td>
                      <td><?= esignature_signer_status_badge($s['status'], (bool) $s['is_locked']); ?></td>
                      <td><?= $s['opened_at'] ? e(_dt($s['opened_at'])) : '-'; ?></td>
                      <td>
                        <?php if ($s['signed_at']) { echo e(_dt($s['signed_at'])); }
                              elseif ($s['declined_at']) { echo e(_dt($s['declined_at'])) . '<br><small class="text-danger">' . e($s['decline_reason']) . '</small>'; }
                              else { echo '-'; } ?>
                      </td>
                      <td>
                        <?= $s['ip_address'] ? e($s['ip_address']) : '-'; ?><br>
                        <small class="text-muted"><?= $s['user_agent'] ? e(esignature_parse_browser($s['user_agent'])) : ''; ?></small>
                      </td>
                      <td>
                        <?php if (in_array($document->status, ['sent', 'in_progress'], true) && !in_array($s['status'], ['signed', 'declined'], true)) { ?>
                          <?php if (in_array($s['status'], ['pending', 'opened'], true) && !$s['is_locked']) { ?>
                            <?= form_open(admin_url('esignature/remind/' . $document->id . '/' . $s['id']), ['style' => 'display:inline;']); ?>
                              <button type="submit" class="btn btn-default btn-xs"><?= _l('esignature_remind_signer'); ?></button>
                            <?= form_close(); ?>
                          <?php } ?>
                          <?= form_open(admin_url('esignature/resend_new_link/' . $document->id . '/' . $s['id']), ['style' => 'display:inline;']); ?>
                            <button type="submit" class="btn btn-info btn-xs"><?= _l('esignature_resend_new_link'); ?></button>
                          <?= form_close(); ?>
                          <?php if (!empty($s['signing_url'])) { ?>
                            <button type="button" class="btn btn-default btn-xs btn-copy-sign-link" data-link="<?= e($s['signing_url']); ?>">
                              <?= _l('esignature_copy_link'); ?>
                            </button>
                          <?php } ?>
                        <?php } else { echo '-'; } ?>
                      </td>
                    </tr>
                  <?php } ?>
                </tbody>
              </table>
            </div>

            <h5 class="tw-mt-4"><?= _l('esignature_activity_log'); ?></h5>
            <div class="table-responsive">
              <table class="table table-condensed table-striped">
                <thead>
                  <tr>
                    <th>Time</th>
                    <th>Event</th>
                    <th>Actor</th>
                    <th>IP</th>
                    <th>Browser</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($events as $ev) { ?>
                    <tr>
                      <td><?= e(_dt($ev['created_at'])); ?></td>
                      <td><span class="label label-default"><?= e(strtoupper(str_replace('_', ' ', $ev['event_type']))); ?></span></td>
                      <td><?= e(trim(($ev['actor_name'] ?: $ev['actor_type']) . ($ev['actor_email'] ? ' (' . $ev['actor_email'] . ')' : ''))); ?></td>
                      <td><?= e($ev['ip_address'] ?: '-'); ?></td>
                      <td><?= e(esignature_parse_browser($ev['user_agent'] ?? '')); ?></td>
                    </tr>
                  <?php } ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>
<?php init_tail(); ?>
<script>
$(function () {
  $('.btn-copy-sign-link').on('click', function () {
    var link = $(this).data('link');
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(link).then(function () {
        alert_float('success', <?= json_encode(_l('esignature_link_copied')); ?>);
      });
    } else {
      prompt('Copy signing link:', link);
    }
  });
});
</script>
</body>
</html>
