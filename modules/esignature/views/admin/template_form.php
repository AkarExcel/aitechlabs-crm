<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php init_head(); ?>
<div id="wrapper">
  <div class="content">
    <div class="row">
      <div class="col-md-10 col-md-offset-1">
        <div class="panel_s">
          <div class="panel-body">
            <h4 class="no-margin tw-mb-4"><?= e($title); ?></h4>
            <?= form_open_multipart(admin_url('esignature/save_template' . ($template ? '/' . $template->id : ''))); ?>

            <div class="row">
              <div class="col-md-6">
                <?= render_input('name', 'Template Name', $template->name ?? '', 'text', ['required' => true]); ?>
              </div>
              <div class="col-md-3">
                <div class="form-group">
                  <label for="template_type">Template Format</label>
                  <select name="template_type" id="template_type" class="selectpicker" data-width="100%">
                    <option value="html" <?= ($template->template_type ?? 'html') === 'html' ? 'selected' : ''; ?>>HTML Contract (Merge Fields -> PDF)</option>
                    <option value="pdf" <?= ($template->template_type ?? '') === 'pdf' ? 'selected' : ''; ?>>PDF Template (Saved Field Layout)</option>
                  </select>
                </div>
              </div>
              <div class="col-md-3 tw-pt-6">
                <div class="checkbox checkbox-primary">
                  <input type="checkbox" name="is_active" id="is_active" value="1" <?= (!isset($template) || $template->is_active) ? 'checked' : ''; ?>>
                  <label for="is_active">Active</label>
                </div>
              </div>
            </div>

            <?= render_textarea('description', 'Description', $template->description ?? ''); ?>

            <div id="tpl-html-wrap">
              <div class="tw-mb-2">
                <label>Click a merge field to insert:</label><br>
                <?php foreach ($mergeFields as $key => $label) { ?>
                  <button type="button" class="btn btn-default btn-xs tw-mb-1 btn-insert-merge" data-key="<?= e($key); ?>" title="<?= e($label); ?>">
                    <?= e($key); ?>
                  </button>
                <?php } ?>
              </div>
              <?= render_textarea('html_content', 'Contract HTML Content', $template->html_content ?? '<h2>Agreement</h2><p>This agreement is entered on {today} between <strong>{companyname}</strong> and <strong>{company}</strong> ({contact_name}).</p>', [], [], '', 'tinymce'); ?>
            </div>

            <div id="tpl-pdf-wrap" style="display:none;">
              <div class="form-group">
                <label for="pdf_file">Upload Base PDF <?= $template && $template->pdf_file ? '(leave empty to keep existing)' : '*'; ?></label>
                <input type="file" name="pdf_file" id="pdf_file" class="form-control" accept="application/pdf,.pdf">
              </div>
              <div class="form-group">
                <label>Signer Roles (comma-separated, up to 10)</label>
                <?php
                  $slots = $template && $template->signer_slots_json ? json_decode($template->signer_slots_json, true) : [['slot' => 1, 'role' => 'Client'], ['slot' => 2, 'role' => 'Company']];
                  $rolesStr = implode(', ', array_column($slots, 'role'));
                ?>
                <input type="text" id="signer-roles-csv" class="form-control" value="<?= e($rolesStr); ?>">
                <input type="hidden" name="signer_slots_json" id="signer_slots_json" value="<?= e(json_encode($slots)); ?>">
              </div>
            </div>

            <div class="text-right tw-mt-4">
              <a href="<?= admin_url('esignature/templates'); ?>" class="btn btn-default"><?= _l('cancel'); ?></a>
              <button type="submit" class="btn btn-primary"><?= _l('save'); ?></button>
            </div>
            <?= form_close(); ?>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>
<?php init_tail(); ?>
<script>
$(function () {
  function syncType() {
    var t = $('#template_type').val();
    $('#tpl-html-wrap').toggle(t === 'html');
    $('#tpl-pdf-wrap').toggle(t === 'pdf');
  }
  $('#template_type').on('change', syncType);
  syncType();

  $('.btn-insert-merge').on('click', function () {
    var k = $(this).data('key');
    if (typeof tinymce !== 'undefined' && tinymce.get('html_content')) {
      tinymce.get('html_content').execCommand('mceInsertContent', false, k);
    } else {
      var $ta = $('textarea[name="html_content"]');
      $ta.val($ta.val() + ' ' + k);
    }
  });

  $('#signer-roles-csv').on('input', function () {
    var parts = $(this).val().split(',').map(function (s) { return s.trim(); }).filter(Boolean).slice(0, 10);
    if (!parts.length) parts = ['Signer 1'];
    var slots = parts.map(function (r, idx) { return { slot: idx + 1, role: r }; });
    $('#signer_slots_json').val(JSON.stringify(slots));
  });
});
</script>
</body>
</html>
