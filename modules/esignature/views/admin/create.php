<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php init_head(); ?>
<div id="wrapper">
  <div class="content">
    <div class="row">
      <div class="col-md-10 col-md-offset-1">
        <div class="panel_s">
          <div class="panel-body">
            <h4 class="no-margin tw-mb-4"><?= _l('esignature_new_document'); ?></h4>
            <?= form_open_multipart(admin_url('esignature/store'), ['id' => 'esign-create-form']); ?>

            <div class="row">
              <div class="col-md-6">
                <?= render_input('title', 'esignature_title', '', 'text', ['required' => true]); ?>
              </div>
              <div class="col-md-6">
                <?= render_input('subject', 'esignature_subject', ''); ?>
              </div>
            </div>

            <div class="row">
              <div class="col-md-4">
                <div class="form-group">
                  <label for="source_type"><?= _l('esignature_source'); ?></label>
                  <select name="source_type" id="source_type" class="selectpicker" data-width="100%">
                    <option value="upload"><?= _l('esignature_source_upload'); ?></option>
                    <option value="html_template"><?= _l('esignature_source_html_template'); ?></option>
                    <option value="pdf_template"><?= _l('esignature_source_pdf_template'); ?></option>
                  </select>
                </div>
              </div>
              <div class="col-md-4" id="wrap-pdf-upload">
                <div class="form-group">
                  <label for="pdf_file"><?= _l('esignature_pdf_file'); ?> *</label>
                  <input type="file" name="pdf_file" id="pdf_file" class="form-control" accept="application/pdf,.pdf">
                </div>
              </div>
              <div class="col-md-4" id="wrap-template-select" style="display:none;">
                <div class="form-group">
                  <label for="template_id"><?= _l('esignature_select_template'); ?> *</label>
                  <select name="template_id" id="template_id" class="selectpicker" data-width="100%" data-live-search="true">
                    <option value="">--</option>
                    <?php foreach ($templates as $tpl) { ?>
                      <option value="<?= (int) $tpl['id']; ?>" data-type="<?= e($tpl['template_type']); ?>">
                        <?= e($tpl['name']); ?> (<?= strtoupper(e($tpl['template_type'])); ?>)
                      </option>
                    <?php } ?>
                  </select>
                </div>
              </div>
            </div>

            <div class="row">
              <div class="col-md-4">
                <div class="form-group">
                  <label for="rel_type"><?= _l('esignature_related_to'); ?></label>
                  <select name="rel_type" id="rel_type" class="selectpicker" data-width="100%">
                    <option value=""><?= _l('esignature_rel_none'); ?></option>
                    <option value="customer" <?= $prefill_rel_type === 'customer' ? 'selected' : ''; ?>><?= _l('esignature_rel_customer'); ?></option>
                    <option value="project" <?= $prefill_rel_type === 'project' ? 'selected' : ''; ?>><?= _l('esignature_rel_project'); ?></option>
                    <option value="lead" <?= $prefill_rel_type === 'lead' ? 'selected' : ''; ?>><?= _l('esignature_rel_lead'); ?></option>
                  </select>
                </div>
              </div>
              <div class="col-md-8" id="wrap-rel-id" style="display:none;">
                <div class="form-group">
                  <label for="rel_id">Record</label>
                  <select name="rel_id" id="rel_id" class="selectpicker" data-width="100%" data-live-search="true"></select>
                </div>
              </div>
            </div>

            <?= render_textarea('message', 'esignature_message', ''); ?>

            <hr />
            <div class="tw-flex tw-justify-between tw-items-center tw-mb-2">
              <h5 class="bold no-margin"><?= _l('esignature_signers'); ?></h5>
              <div>
                <button type="button" class="btn btn-default btn-xs" id="btn-pick-contact" style="display:none;">+ Add from Linked Contacts</button>
                <button type="button" class="btn btn-info btn-xs" id="btn-add-signer">+ <?= _l('esignature_add_signer'); ?></button>
              </div>
            </div>

            <div id="signers-list"></div>

            <hr />
            <div class="row">
              <div class="col-md-4">
                <?= render_date_input('expires_at', 'esignature_expires_at'); ?>
              </div>
              <div class="col-md-4">
                <?= render_input('reminder_interval_days', 'esignature_reminder_days', '0', 'number', ['min' => 0, 'max' => 90]); ?>
                <small class="text-muted"><?= _l('esignature_reminder_days_help'); ?></small>
              </div>
              <div class="col-md-4 tw-pt-4">
                <div class="checkbox checkbox-primary">
                  <input type="checkbox" name="signing_order_enabled" id="signing_order_enabled" value="1">
                  <label for="signing_order_enabled"><?= _l('esignature_signing_order'); ?></label>
                </div>
                <div class="checkbox checkbox-primary">
                  <input type="checkbox" name="require_access_code" id="require_access_code" value="1">
                  <label for="require_access_code"><?= _l('esignature_require_access_code'); ?></label>
                </div>
                <div class="checkbox checkbox-primary">
                  <input type="checkbox" name="require_esign_consent" id="require_esign_consent" value="1" checked>
                  <label for="require_esign_consent"><?= _l('esignature_require_consent'); ?></label>
                </div>
              </div>
            </div>

            <div class="text-right tw-mt-4">
              <a href="<?= admin_url('esignature'); ?>" class="btn btn-default"><?= _l('cancel'); ?></a>
              <button type="submit" class="btn btn-primary">Next: <?= _l('esignature_design_fields'); ?> &rarr;</button>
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
  var relData = {
    customer: <?= json_encode(array_map(fn($c) => ['id' => $c['userid'], 'label' => $c['company']], $clients)); ?>,
    project:  <?= json_encode(array_map(fn($p) => ['id' => $p['id'], 'label' => $p['name']], $projects)); ?>,
    lead:     <?= json_encode(array_map(fn($l) => ['id' => $l['id'], 'label' => $l['name'] . ($l['company'] ? ' (' . $l['company'] . ')' : '')], $leads)); ?>
  };
  var staffList = <?= json_encode(array_map(fn($s) => ['id' => $s['staffid'], 'name' => trim($s['firstname'] . ' ' . $s['lastname']), 'email' => $s['email']], $staff)); ?>;
  var linkedContacts = [];

  function toggleSource() {
    var st = $('#source_type').val();
    $('#wrap-pdf-upload').toggle(st === 'upload');
    $('#wrap-template-select').toggle(st !== 'upload');
    if (st !== 'upload') {
      var expected = st === 'html_template' ? 'html' : 'pdf';
      $('#template_id option').each(function () {
        var t = $(this).data('type');
        $(this).toggle(!t || t === expected);
      });
      $('#template_id').val('').selectpicker('refresh');
    }
  }
  $('#source_type').on('change', toggleSource);

  function populateRel(selectedId) {
    var rt = $('#rel_type').val();
    var $sel = $('#rel_id').empty();
    if (!rt) {
      $('#wrap-rel-id').hide();
      $('#btn-pick-contact').hide();
      linkedContacts = [];
      return;
    }
    $('#wrap-rel-id').show();
    $sel.append('<option value="">--</option>');
    (relData[rt] || []).forEach(function (item) {
      $sel.append($('<option>').val(item.id).text(item.label).prop('selected', String(item.id) === String(selectedId || '')));
    });
    $sel.selectpicker('refresh');
    if (selectedId) loadLinkedContacts();
  }

  function loadLinkedContacts() {
    var rt = $('#rel_type').val();
    var ri = $('#rel_id').val();
    if (!rt || !ri) {
      linkedContacts = [];
      $('#btn-pick-contact').hide();
      return;
    }
    $.getJSON(admin_url + 'esignature/get_relation_contacts_ajax', { rel_type: rt, rel_id: ri }, function (res) {
      linkedContacts = res.contacts || [];
      $('#btn-pick-contact').toggle(linkedContacts.length > 0);
    });
  }

  $('#rel_type').on('change', function () { populateRel(''); });
  $('#rel_id').on('change', loadLinkedContacts);

  function addSignerRow(prefill) {
    if ($('.signer-row').length >= 10) {
      alert_float('warning', 'Maximum 10 signers allowed.');
      return;
    }
    prefill = prefill || {};
    var idx = $('.signer-row').length + 1;
    var staffOpts = '<option value="">-- Pick Staff --</option>';
    staffList.forEach(function (s) {
      staffOpts += '<option value="' + s.id + '" data-name="' + $('<div>').text(s.name).html() + '" data-email="' + $('<div>').text(s.email).html() + '">' + $('<div>').text(s.name + ' (' + s.email + ')').html() + '</option>';
    });
    var contactOpts = '<option value="">-- Pick Linked Contact --</option>';
    linkedContacts.forEach(function (c) {
      contactOpts += '<option value="' + (c.contact_id || '') + '" data-name="' + $('<div>').text(c.name).html() + '" data-email="' + $('<div>').text(c.email).html() + '">' + $('<div>').text(c.name + ' (' + c.email + ')').html() + '</option>';
    });

    var $row = $('<div class="well well-sm signer-row tw-mb-2">' +
      '<div class="row">' +
      '  <div class="col-md-1"><strong class="signer-order-num">#' + idx + '</strong></div>' +
      '  <div class="col-md-3">' +
      '    <select name="signer_source[]" class="form-control signer-src">' +
      '      <option value="custom">Custom</option>' +
      '      <option value="contact">Customer Contact</option>' +
      '      <option value="staff">Staff Member</option>' +
      '    </select>' +
      '    <select class="form-control tw-mt-1 signer-picker-staff" style="display:none;">' + staffOpts + '</select>' +
      '    <select class="form-control tw-mt-1 signer-picker-contact" style="display:none;">' + contactOpts + '</select>' +
      '    <input type="hidden" name="signer_contact_id[]" class="signer-contact-id" value="' + (prefill.contact_id || '') + '">' +
      '    <input type="hidden" name="signer_staff_id[]" class="signer-staff-id" value="' + (prefill.staff_id || '') + '">' +
      '  </div>' +
      '  <div class="col-md-3"><input type="text" name="signer_name[]" class="form-control signer-name" placeholder="Full Name" required value="' + $('<div>').text(prefill.name || '').html() + '"></div>' +
      '  <div class="col-md-4"><input type="email" name="signer_email[]" class="form-control signer-email" placeholder="Email" required value="' + $('<div>').text(prefill.email || '').html() + '"></div>' +
      '  <div class="col-md-1 text-right"><button type="button" class="btn btn-danger btn-xs btn-rm-signer">&times;</button></div>' +
      '</div></div>');

    if (prefill.source_type) $row.find('.signer-src').val(prefill.source_type);
    $('#signers-list').append($row);
    renumberSigners();
  }

  function renumberSigners() {
    $('.signer-row').each(function (i) {
      $(this).find('.signer-order-num').text('#' + (i + 1));
    });
  }

  $('#signers-list').on('change', '.signer-src', function () {
    var $row = $(this).closest('.signer-row');
    var v = $(this).val();
    $row.find('.signer-picker-staff').toggle(v === 'staff');
    $row.find('.signer-picker-contact').toggle(v === 'contact');
  });

  $('#signers-list').on('change', '.signer-picker-staff', function () {
    var $opt = $(this).find('option:selected');
    var $row = $(this).closest('.signer-row');
    $row.find('.signer-staff-id').val($(this).val());
    if ($opt.data('name')) $row.find('.signer-name').val($opt.data('name'));
    if ($opt.data('email')) $row.find('.signer-email').val($opt.data('email'));
  });

  $('#signers-list').on('change', '.signer-picker-contact', function () {
    var $opt = $(this).find('option:selected');
    var $row = $(this).closest('.signer-row');
    $row.find('.signer-contact-id').val($(this).val());
    if ($opt.data('name')) $row.find('.signer-name').val($opt.data('name'));
    if ($opt.data('email')) $row.find('.signer-email').val($opt.data('email'));
  });

  $('#signers-list').on('click', '.btn-rm-signer', function () {
    if ($('.signer-row').length > 1) {
      $(this).closest('.signer-row').remove();
      renumberSigners();
    }
  });

  $('#btn-add-signer').on('click', function () { addSignerRow(); });
  $('#btn-pick-contact').on('click', function () {
    if (linkedContacts.length) addSignerRow(linkedContacts[0]);
  });

  addSignerRow();
  populateRel(<?= json_encode($prefill_rel_id); ?>);
});
</script>
</body>
</html>
