<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php init_head(); ?>
<link rel="stylesheet" href="<?= module_dir_url(ESIGNATURE_MODULE_NAME, 'assets/css/esignature.css'); ?>">
<div id="wrapper">
  <div class="content">
    <div class="panel_s">
      <div class="panel-body">
        <div class="tw-flex tw-justify-between tw-items-center tw-mb-3">
          <h4 class="no-margin"><?= e($template->name); ?> &mdash; Template Fields</h4>
          <a href="<?= admin_url('esignature/templates'); ?>" class="btn btn-default btn-sm"><?= _l('back'); ?></a>
        </div>

        <?php if ($template->render_mode === 'raster_images') { ?>
          <div class="alert alert-info" id="esign-raster-status" style="<?= $needsClientRaster ? '' : 'display:none;'; ?>">
            <?= _l('esignature_raster_notice'); ?>
          </div>
        <?php } ?>

        <div class="esign-designer-wrap">
          <div class="esign-sidebar panel panel-default">
            <div class="panel-body">
              <div class="form-group">
                <label for="esign-active-signer">Assign Fields To Role Slot</label>
                <select id="esign-active-signer" class="form-control">
                  <?php foreach ($slots as $sl) { ?>
                    <option value="<?= (int) $sl['slot']; ?>">
                      Slot #<?= (int) $sl['slot']; ?>: <?= e($sl['role']); ?>
                    </option>
                  <?php } ?>
                </select>
              </div>

              <button type="button" class="btn btn-default btn-sm esign-palette-btn active" data-type="signature"><?= _l('esignature_field_signature'); ?></button>
              <button type="button" class="btn btn-default btn-sm esign-palette-btn" data-type="initials"><?= _l('esignature_field_initials'); ?></button>
              <button type="button" class="btn btn-default btn-sm esign-palette-btn" data-type="date"><?= _l('esignature_field_date'); ?></button>
              <button type="button" class="btn btn-default btn-sm esign-palette-btn" data-type="name"><?= _l('esignature_field_name'); ?></button>
              <button type="button" class="btn btn-default btn-sm esign-palette-btn" data-type="text"><?= _l('esignature_field_text'); ?></button>
              <button type="button" class="btn btn-default btn-sm esign-palette-btn" data-type="checkbox"><?= _l('esignature_field_checkbox'); ?></button>

              <div id="esign-selected-props" class="tw-mt-4 tw-pt-3 tw-border-t" style="display:none;">
                <div class="checkbox checkbox-primary">
                  <input type="checkbox" id="esign-field-required" checked>
                  <label for="esign-field-required"><?= _l('esignature_field_required'); ?></label>
                </div>
                <div class="form-group">
                  <label for="esign-field-label">Label</label>
                  <input type="text" id="esign-field-label" class="form-control input-sm">
                </div>
              </div>

              <hr />
              <p class="text-muted">Placed fields: <strong id="esign-field-count"><?= count($fields); ?></strong></p>

              <?= form_open(admin_url('esignature/save_template_design/' . $template->id)); ?>
              <input type="hidden" name="fields_json" id="esign-fields-json" value="<?= e(json_encode($fields)); ?>">
              <button type="submit" id="esign-save-draft" class="btn btn-primary btn-block">Save Template Layout</button>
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
  var slotSigners = <?= json_encode(array_map(fn($s) => ['id' => $s['slot'], 'name' => $s['role']], $slots)); ?>;
  initEsignatureDesigner({
    pdfUrl: <?= json_encode($pdfUrl); ?>,
    workerSrc: <?= json_encode(module_dir_url(ESIGNATURE_MODULE_NAME, 'assets/vendor/pdfjs/pdf.worker.min.js')); ?>,
    signers: slotSigners,
    initialFields: <?= json_encode($fields); ?>,
    colors: <?= json_encode($colors); ?>,
    needsClientRaster: <?= $needsClientRaster ? 'true' : 'false'; ?>,
    rasterUploadUrl: <?= json_encode(admin_url('esignature/save_template_raster_page/' . $template->id)); ?>,
    isTemplate: true
  });
});
</script>
</body>
</html>
