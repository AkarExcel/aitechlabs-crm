<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php init_head(); ?>
<link rel="stylesheet" href="<?= module_dir_url(ESIGNATURE_MODULE_NAME, 'assets/css/esignature.css'); ?>">
<div id="wrapper">
  <div class="content">
    <div class="panel_s">
      <div class="panel-body">
        <div class="tw-flex tw-justify-between tw-items-center tw-mb-3">
          <h4 class="no-margin"><?= e($document->title); ?> &mdash; <?= _l('esignature_design_fields'); ?></h4>
          <a href="<?= admin_url('esignature'); ?>" class="btn btn-default btn-sm"><?= _l('back'); ?></a>
        </div>

        <?php if ($document->render_mode === 'raster_images') { ?>
          <div class="alert alert-info" id="esign-raster-status" style="<?= $needsClientRaster ? '' : 'display:none;'; ?>">
            <?= _l('esignature_raster_notice'); ?>
          </div>
        <?php } ?>

        <div class="esign-designer-wrap">
          <div class="esign-sidebar panel panel-default">
            <div class="panel-body">
              <div class="form-group">
                <label for="esign-active-signer">Assign Fields To Signer</label>
                <select id="esign-active-signer" class="form-control">
                  <?php foreach ($signers as $idx => $s) { ?>
                    <option value="<?= (int) $s['id']; ?>">
                      #<?= (int) $s['signer_order']; ?> <?= e($s['name']); ?> (<?= e($s['email']); ?>)
                    </option>
                  <?php } ?>
                </select>
              </div>

              <label>Click a Tool, Then Click Page</label>
              <button type="button" class="btn btn-default btn-sm esign-palette-btn active" data-type="signature">
                <i class="fa-solid fa-signature"></i> <?= _l('esignature_field_signature'); ?>
              </button>
              <button type="button" class="btn btn-default btn-sm esign-palette-btn" data-type="initials">
                <i class="fa-solid fa-font"></i> <?= _l('esignature_field_initials'); ?>
              </button>
              <button type="button" class="btn btn-default btn-sm esign-palette-btn" data-type="date">
                <i class="fa-regular fa-calendar"></i> <?= _l('esignature_field_date'); ?>
              </button>
              <button type="button" class="btn btn-default btn-sm esign-palette-btn" data-type="name">
                <i class="fa-regular fa-user"></i> <?= _l('esignature_field_name'); ?>
              </button>
              <button type="button" class="btn btn-default btn-sm esign-palette-btn" data-type="text">
                <i class="fa-solid fa-i-cursor"></i> <?= _l('esignature_field_text'); ?>
              </button>
              <button type="button" class="btn btn-default btn-sm esign-palette-btn" data-type="checkbox">
                <i class="fa-regular fa-square-check"></i> <?= _l('esignature_field_checkbox'); ?>
              </button>

              <div id="esign-selected-props" class="tw-mt-4 tw-pt-3 tw-border-t" style="display:none;">
                <h5 class="bold">Selected Field</h5>
                <div class="checkbox checkbox-primary">
                  <input type="checkbox" id="esign-field-required" checked>
                  <label for="esign-field-required"><?= _l('esignature_field_required'); ?></label>
                </div>
                <div class="form-group">
                  <label for="esign-field-label">Label / Placeholder</label>
                  <input type="text" id="esign-field-label" class="form-control input-sm">
                </div>
              </div>

              <hr />
              <p class="text-muted">Placed fields: <strong id="esign-field-count"><?= count($fields); ?></strong></p>

              <?= form_open(admin_url('esignature/save_design/' . $document->id), ['id' => 'esign-design-form']); ?>
              <input type="hidden" name="fields_json" id="esign-fields-json" value="<?= e(json_encode($fields)); ?>">
              <input type="hidden" name="submit_action" id="esign-submit-action" value="draft">
              <button type="submit" id="esign-save-draft" class="btn btn-default btn-block" onclick="$('#esign-submit-action').val('draft');">
                <?= _l('esignature_save_draft'); ?>
              </button>
              <button type="submit" id="esign-send-btn" class="btn btn-primary btn-block tw-mt-2" onclick="$('#esign-submit-action').val('send');">
                <i class="fa-regular fa-paper-plane"></i> <?= _l('esignature_send_document'); ?>
              </button>
              <?= form_close(); ?>
            </div>
          </div>

          <div class="esign-canvas-col">
            <div id="esign-pages-container"></div>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>
<?php init_tail(); ?>
<script src="<?= module_dir_url(ESIGNATURE_MODULE_NAME, 'assets/vendor/pdfjs/pdf.min.js'); ?>"></script>
<script src="<?= module_dir_url(ESIGNATURE_MODULE_NAME, 'assets/js/designer.js'); ?>"></script>
<script>
$(function () {
  initEsignatureDesigner({
    pdfUrl: <?= json_encode($pdfUrl); ?>,
    workerSrc: <?= json_encode(module_dir_url(ESIGNATURE_MODULE_NAME, 'assets/vendor/pdfjs/pdf.worker.min.js')); ?>,
    signers: <?= json_encode($signers); ?>,
    initialFields: <?= json_encode($fields); ?>,
    colors: <?= json_encode($colors); ?>,
    needsClientRaster: <?= $needsClientRaster ? 'true' : 'false'; ?>,
    rasterUploadUrl: <?= json_encode(admin_url('esignature/save_raster_page/' . $document->id)); ?>,
    isTemplate: false
  });
});
</script>
</body>
</html>
