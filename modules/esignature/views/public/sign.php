<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<div class="col-md-12">
  <div class="esign-public-topbar">
    <div>
      <h4 class="no-margin bold"><?= e($document->title); ?></h4>
      <small class="text-muted">Signing as <strong><?= e($signer->name); ?></strong> (<?= e($signer->email); ?>)</small>
    </div>
    <div class="tw-flex tw-flex-wrap tw-items-center tw-gap-2">
      <button type="button" id="esign-next-btn" class="btn btn-info btn-sm">
        <?= _l('esignature_next_field'); ?> (<span id="esign-remaining-count">0</span>)
      </button>
      <button type="button" class="btn btn-danger btn-sm" data-toggle="modal" data-target="#esignDeclineModal">
        <?= _l('esignature_decline_signing'); ?>
      </button>
    </div>
  </div>

  <div class="esign-canvas-col">
    <div id="esign-sign-pages"></div>
  </div>

  <div class="panel_s tw-mt-4">
    <div class="panel-body">
      <?= form_open(site_url('esignature/sign/' . $rawToken . '/submit'), ['id' => 'esign-submit-form']); ?>
      <div id="esign-hidden-fields"></div>

      <?php if ((int) $document->require_esign_consent === 1) { ?>
        <div class="checkbox checkbox-primary">
          <input type="checkbox" name="agree_electronic" id="agree_electronic" value="1" required>
          <label for="agree_electronic"><?= _l('esignature_agree_electronic'); ?></label>
        </div>
      <?php } ?>

      <div class="text-right tw-mt-3">
        <button type="submit" class="btn btn-success btn-lg">
          <i class="fa-solid fa-check"></i> <?= _l('esignature_finish_signing'); ?>
        </button>
      </div>
      <?= form_close(); ?>
    </div>
  </div>
</div>

<!-- Signature / Initials Modal -->
<div class="modal fade" id="esignSigModal" tabindex="-1" role="dialog">
  <div class="modal-dialog" role="document">
    <div class="modal-content">
      <div class="modal-header">
        <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
        <h4 class="modal-title" id="esignSigModalTitle">Add Signature</h4>
      </div>
      <div class="modal-body">
        <ul class="nav nav-tabs" id="esignSigTabs" role="tablist">
          <li role="presentation" class="active"><a href="#esign-tab-draw" role="tab" data-toggle="tab"><?= _l('esignature_draw_signature'); ?></a></li>
          <li role="presentation"><a href="#esign-tab-type" role="tab" data-toggle="tab"><?= _l('esignature_type_signature'); ?></a></li>
          <li role="presentation"><a href="#esign-tab-upload" role="tab" data-toggle="tab"><?= _l('esignature_upload_signature'); ?></a></li>
        </ul>
        <div class="tab-content tw-pt-3">
          <div role="tabpanel" class="tab-pane active" id="esign-tab-draw">
            <div class="esign-sig-canvas-wrap">
              <canvas id="esign-draw-canvas"></canvas>
            </div>
            <button type="button" id="esign-draw-clear" class="btn btn-default btn-xs tw-mt-2"><?= _l('clear'); ?></button>
          </div>
          <div role="tabpanel" class="tab-pane" id="esign-tab-type">
            <div class="form-group">
              <label for="esign-type-input">Type your name or initials</label>
              <input type="text" id="esign-type-input" class="form-control input-lg" value="<?= e($signer->name); ?>" style="font-family: Georgia, serif; font-style: italic; font-size: 24px;">
            </div>
          </div>
          <div role="tabpanel" class="tab-pane" id="esign-tab-upload">
            <div class="form-group">
              <label for="esign-upload-input">Upload signature image (PNG or JPG)</label>
              <input type="file" id="esign-upload-input" class="form-control" accept="image/png,image/jpeg">
            </div>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" id="esign-reuse-sig-btn" class="btn btn-info pull-left" style="display:none;">Use Same Signature</button>
        <button type="button" class="btn btn-default" data-dismiss="modal"><?= _l('cancel'); ?></button>
        <button type="button" id="esign-apply-sig-btn" class="btn btn-primary">Apply</button>
      </div>
    </div>
  </div>
</div>

<!-- Decline Modal -->
<div class="modal fade" id="esignDeclineModal" tabindex="-1" role="dialog">
  <div class="modal-dialog" role="document">
    <div class="modal-content">
      <?= form_open(site_url('esignature/sign/' . $rawToken . '/decline')); ?>
      <div class="modal-header">
        <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
        <h4 class="modal-title"><?= _l('esignature_decline_signing'); ?></h4>
      </div>
      <div class="modal-body">
        <div class="form-group">
          <label for="decline_reason"><?= _l('esignature_decline_reason'); ?> *</label>
          <textarea name="decline_reason" id="decline_reason" class="form-control" rows="4" required></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-default" data-dismiss="modal"><?= _l('cancel'); ?></button>
        <button type="submit" class="btn btn-danger"><?= _l('esignature_decline_signing'); ?></button>
      </div>
      <?= form_close(); ?>
    </div>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
  initEsignatureSigner({
    renderMode: <?= json_encode($document->render_mode); ?>,
    pageCount: <?= (int) $document->page_count; ?>,
    pdfUrl: <?= json_encode($pdfUrl); ?>,
    pageBase: <?= json_encode($pageBase); ?>,
    workerSrc: <?= json_encode(module_dir_url(ESIGNATURE_MODULE_NAME, 'assets/vendor/pdfjs/pdf.worker.min.js')); ?>,
    fields: <?= json_encode($fields); ?>,
    signerName: <?= json_encode($signer->name); ?>,
    todayDate: <?= json_encode($todayDate); ?>
  });
});
</script>
