<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php
$CI = &get_instance();
$CI->load->model('esignature/esignature_model');
$CI->load->helper('esignature/esignature');
$docs = $CI->esignature_model->get_documents_by_relation('customer', (int) $client->userid);
?>
<h4 class="customer-profile-group-heading"><?= _l('esignature'); ?></h4>
<?php if (staff_can('create', ESIGNATURE_MODULE_NAME)) { ?>
  <a href="<?= admin_url('esignature/create?rel_type=customer&rel_id=' . (int) $client->userid); ?>" class="btn btn-primary tw-mb-3">
    <i class="fa-regular fa-plus"></i> <?= _l('esignature_new_document'); ?>
  </a>
<?php } ?>
<table class="table dt-table">
  <thead>
    <tr>
      <th>#</th>
      <th><?= _l('esignature_title'); ?></th>
      <th>Status</th>
      <th><?= _l('date_created'); ?></th>
    </tr>
  </thead>
  <tbody>
    <?php foreach ($docs as $d) { ?>
      <tr>
        <td><?= (int) $d['id']; ?></td>
        <td><a href="<?= admin_url('esignature/view/' . $d['id']); ?>"><?= e($d['title']); ?></a></td>
        <td><?= esignature_status_badge($d['status']); ?></td>
        <td><?= e(_dt($d['created_at'])); ?></td>
      </tr>
    <?php } ?>
  </tbody>
</table>
