<?php

// Menu / list page. Most status/role/stage/action labels are deliberately
// NOT duplicated here - fund_request_imprest_status_label()/_stage_label()/
// _action_label() in helpers/fund_request_imprest_helper.php reuse the
// existing fund_request_status_*/fund_request_stage_*/
// fund_request_activity_* keys from fund_request_lang.php wherever the
// wording is identical; only what's genuinely new to the imprest flow is
// listed below.
$lang['fund_request_imprest_menu'] = 'Imprest Requests';
$lang['fund_request_imprest_requests'] = 'Imprest Requests';
$lang['fund_request_imprest_new_request'] = 'New Imprest Request';
$lang['fund_request_imprest_status_closed'] = 'Closed';

// Create form
$lang['fund_request_imprest_form_title'] = 'IMPREST REQUEST';
$lang['fund_request_imprest_title'] = 'Title';
$lang['fund_request_imprest_title_placeholder'] = 'A short title for this cash advance';
$lang['fund_request_imprest_note'] = 'Note';
$lang['fund_request_imprest_note_hint'] = 'Optional context for the Operations Manager and MD.';
$lang['fund_request_imprest_linked_requests'] = 'Fund Requests to Cover';
$lang['fund_request_imprest_linked_requests_hint'] = 'Select the pending-disbursement fund requests this imprest is meant to pay for.';
$lang['fund_request_imprest_no_eligible_requests'] = 'There are no fund requests currently awaiting disbursement to bundle into an imprest.';
$lang['fund_request_imprest_misc_items'] = 'Miscellaneous / Petty Cash';
$lang['fund_request_imprest_misc_items_hint'] = 'Add any other amounts needed that aren\'t tied to an existing fund request.';
$lang['fund_request_imprest_misc_description'] = 'Description';
$lang['fund_request_imprest_misc_description_placeholder'] = 'What this amount is for';
$lang['fund_request_imprest_add_misc_item'] = 'Add Item';
$lang['fund_request_imprest_grand_total'] = 'Total Requested';
$lang['fund_request_imprest_submit_request'] = 'Submit Imprest Request';

// Alerts
$lang['fund_request_imprest_created_success'] = 'Imprest request submitted successfully.';
$lang['fund_request_imprest_created_failed'] = 'Could not submit this imprest request. Make sure you\'ve selected at least one fund request or miscellaneous item, and that nothing you selected has since been bundled into another imprest.';
$lang['fund_request_imprest_not_found'] = 'Imprest request not found, or you do not have permission to view it.';
$lang['fund_request_imprest_retirement_note_required'] = 'A note is required to retire a miscellaneous item - there is no linked fund request to prove the spend.';
$lang['fund_request_imprest_item_retired_success'] = 'Item retired and accounted for.';

// Detail page
$lang['fund_request_imprest_items'] = 'Bundled Items';
$lang['fund_request_imprest_item_type'] = 'Type';
$lang['fund_request_imprest_item_type_linked'] = 'Fund Request';
$lang['fund_request_imprest_item_type_misc'] = 'Miscellaneous';
$lang['fund_request_imprest_item_retired'] = 'Retired';
$lang['fund_request_imprest_item_pending'] = 'Not Yet Retired';
$lang['fund_request_imprest_amount_accounted'] = 'Amount Accounted For';
$lang['fund_request_imprest_amount_left'] = 'Amount Left';
$lang['fund_request_imprest_retirement_receipt'] = 'Retirement Receipt';

// Retirement / close-out panel
$lang['fund_request_imprest_retire_panel_title'] = 'Retire and Account for This Imprest';
$lang['fund_request_imprest_retire_panel_hint'] = 'Select each item as you pay it out. Retiring a fund request item also marks that original request as disbursed. The imprest closes automatically once every item is retired.';
$lang['fund_request_imprest_select_item_to_retire'] = 'Item to retire';
$lang['fund_request_imprest_retirement_note'] = 'Note';
$lang['fund_request_imprest_retirement_note_placeholder'] = 'What this was spent on (required for miscellaneous items)';
$lang['fund_request_imprest_confirm_retirement'] = 'Confirm Retirement';
$lang['fund_request_imprest_all_items_retired'] = 'Every item on this imprest has been retired and accounted for.';

// Activity log
$lang['fund_request_imprest_activity_item_retired'] = 'Item retired';

// In-app (bell icon) notification descriptions
$lang['not_fund_request_imprest_action_required'] = 'An imprest request awaits your action.';
$lang['not_fund_request_imprest_rejected'] = 'An imprest request was rejected.';
$lang['not_fund_request_imprest_disbursed'] = 'An imprest request has been disbursed.';
$lang['not_fund_request_imprest_closed'] = 'An imprest request has been fully accounted for and closed.';

// Search on the imprest list (1.1.1)
$lang['fund_request_imprest_search_placeholder'] = 'Search by reference, title, note, name, account, item, bundled fund request or amount';
$lang['fund_request_imprest_search_part_accounted'] = 'Partly accounted';
$lang['fund_request_imprest_search_none'] = 'No imprest requests match your search.';
