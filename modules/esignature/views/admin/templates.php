<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php init_head(); ?>
<div id="wrapper">
  <div class="content">
    <div class="row">
      <div class="col-md-12">
        <div class="_buttons tw-mb-3">
          <a href="<?= admin_url('esignature/template'); ?>" class="btn btn-primary">
            <i class="fa-regular fa-plus"></i> <?= _l('esignature_new_template'); ?>
          </a>
          <a href="<?= admin_url('esignature'); ?>" class="btn btn-default"><?= _l('esignature_documents'); ?></a>
        </div>
        <div class="panel_s">
          <div class="panel-body">
            <table class="table dt-table">
              <thead>
                <tr>
                  <th>#</th>
                  <th>Name</th>
                  <th>Type</th>
                  <th>Description</th>
                  <th>Active</th>
                  <th>Actions</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($templates as $t) { ?>
                  <tr>
                    <td><?= (int) $t['id']; ?></td>
                    <td><strong><?= e($t['name']); ?></strong></td>
                    <td><span class="label label-info"><?= strtoupper(e($t['template_type'])); ?></span></td>
                    <td><?= e($t['description'] ?? ''); ?></td>
                    <td><?= $t['is_active'] ? 'Yes' : 'No'; ?></td>
                    <td>
                      <a href="<?= admin_url('esignature/template/' . $t['id']); ?>" class="btn btn-default btn-xs"><?= _l('edit'); ?></a>
                      <?php if ($t['template_type'] === 'pdf' && !empty($t['pdf_file'])) { ?>
                        <a href="<?= admin_url('esignature/template_design/' . $t['id']); ?>" class="btn btn-info btn-xs">Place Fields</a>
                      <?php } ?>
                      <a href="<?= admin_url('esignature/delete_template/' . $t['id']); ?>" class="btn btn-danger btn-xs _delete"><?= _l('delete'); ?></a>
                    </td>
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
<?php init_tail(); ?>
</body>
</html>
