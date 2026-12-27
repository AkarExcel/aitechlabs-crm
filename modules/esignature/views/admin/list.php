<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php init_head(); ?>
<div id="wrapper">
  <div class="content">
    <div class="row">
      <div class="col-md-12">
        <div class="_buttons tw-mb-3">
          <?php if (staff_can('create', ESIGNATURE_MODULE_NAME)) { ?>
            <a href="<?= admin_url('esignature/create'); ?>" class="btn btn-primary">
              <i class="fa-regular fa-plus tw-mr-1"></i> <?= _l('esignature_new_document'); ?>
            </a>
          <?php } ?>
          <?php if (staff_can('templates', ESIGNATURE_MODULE_NAME)) { ?>
            <a href="<?= admin_url('esignature/templates'); ?>" class="btn btn-default">
              <i class="fa-regular fa-file-lines tw-mr-1"></i> <?= _l('esignature_templates'); ?>
            </a>
          <?php } ?>
        </div>
        <div class="panel_s">
          <div class="panel-body">
            <?php render_datatable([
              '#',
              _l('esignature_title'),
              'Status',
              'Signed',
              'Linked To',
              _l('date_created'),
              _l('esignature_expires_at'),
            ], 'esignature-documents'); ?>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>
<?php init_tail(); ?>
<script>
  $(function () {
    initDataTable('.table-esignature-documents', admin_url + 'esignature/table', [0], [0], {}, [0, 'desc']);
  });
</script>
</body>
</html>
