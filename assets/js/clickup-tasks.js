(function ($) {
  'use strict';

  var cfg = window.CLICKUP_TASKS_CONFIG || {};
  var state = {
    viewMode: cfg.viewMode || 'list',
    groupBy: sessionStorage.getItem('cu_tasks_group_by') || 'status',
    sortBy: sessionStorage.getItem('cu_tasks_sort_by') || 'duedate',
    sortDir: 'ASC',
    search: '',
    status: '',
    priority: '',
    assignee: '',
    myTasks: false,
    hideCompleted: sessionStorage.getItem('cu_tasks_hide_completed') === '1',
    selectedIds: {},
    collapsedGroups: JSON.parse(sessionStorage.getItem('cu_tasks_collapsed') || '{}'),
    calendar: null,
    isRefreshing: false,
  };

  function esc(str) {
    if (str === null || str === undefined) return '';
    return String(str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function withCsrf(payload) {
    var data = $.extend({}, payload || {});
    if (typeof csrfData !== 'undefined' && csrfData.token_name) {
      data[csrfData.token_name] = csrfData.hash;
    }
    return data;
  }

  function syncToolbarUI() {
    $('#cu-group-by').val(state.groupBy);
    $('#cu-sort-by').val(state.sortBy);
    $('#cu-filter-priority').val(state.priority);
    $('#cu-filter-assignee').val(state.assignee);
    $('#cu-filter-my-tasks')
      .toggleClass('is-active', state.myTasks)
      .attr('aria-pressed', state.myTasks ? 'true' : 'false');
    $('#cu-filter-hide-completed')
      .toggleClass('is-active', state.hideCompleted)
      .attr('aria-pressed', state.hideCompleted ? 'true' : 'false');

    $('#cu-status-strip .cu-status-chip').each(function () {
      var val = String($(this).data('status-filter') || '');
      $(this).toggleClass('is-active', val === String(state.status));
    });

    var hasFilters =
      state.search !== '' ||
      state.status !== '' ||
      state.priority !== '' ||
      state.assignee !== '' ||
      state.myTasks ||
      state.hideCompleted;
    $('#cu-clear-filters').toggleClass('hide', !hasFilters);
  }

  function updateSummaryStrip(summary) {
    if (!Array.isArray(summary)) return;
    var total = 0;
    summary.forEach(function (s) {
      total += parseInt(s.total_tasks || 0, 10);
      $('#cu-status-strip .cu-status-chip[data-status-filter="' + s.status_id + '"] .cu-chip-count').text(s.total_tasks);
    });
    $('#cu-status-strip .cu-status-chip[data-status-filter=""] .cu-chip-count').text(total);
    $('#cu-total-count').text(total);
  }

  function renderAssigneesCell(task) {
    var html = '<div class="cu-row-assignees">';
    if (task.assignees && task.assignees.length) {
      html += '<div class="cu-avatar-stack">';
      task.assignees.slice(0, 4).forEach(function (a) {
        html +=
          '<img src="' +
          esc(a.avatar) +
          '" alt="' +
          esc(a.full_name) +
          '" class="cu-avatar-img" data-toggle="tooltip" title="' +
          esc(a.full_name) +
          '" />';
      });
      if (task.assignees.length > 4) {
        html += '<span class="cu-avatar-more">+' + (task.assignees.length - 4) + '</span>';
      }
      html += '</div>';
    } else {
      html += '<span class="cu-placeholder-muted"><i class="fa-regular fa-user"></i></span>';
    }

    if (task.can_edit) {
      var assignedIds = {};
      (task.assignees || []).forEach(function (a) {
        assignedIds[a.id] = true;
      });
      html += '<div class="dropdown cu-inline-dropdown cu-assignee-dropdown">';
      html +=
        '<button type="button" class="cu-inline-icon-btn dropdown-toggle" data-toggle="dropdown" title="Assign staff"><i class="fa-solid fa-plus"></i></button>';
      html += '<ul class="dropdown-menu cu-staff-dropdown-menu">';
      (cfg.staff || []).forEach(function (member) {
        var checked = !!assignedIds[member.id];
        html +=
          '<li><a href="#" class="cu-toggle-assignee' +
          (checked ? ' is-selected' : '') +
          '" data-task-id="' +
          task.id +
          '" data-staff-id="' +
          member.id +
          '">' +
          '<img src="' +
          esc(member.avatar) +
          '" class="cu-dropdown-avatar" />' +
          '<span>' +
          esc(member.full_name) +
          '</span>' +
          (checked ? '<i class="fa-solid fa-check cu-check-mark"></i>' : '') +
          '</a></li>';
      });
      html += '</ul></div>';
    }
    html += '</div>';
    return html;
  }

  function renderPriorityCell(task) {
    var isComplete = task.status === parseInt(cfg.completeStatusId || 5, 10);
    if (!task.can_edit || isComplete) {
      return (
        '<span class="cu-priority-chip" style="color:' +
        esc(task.priority_color) +
        ';"><i class="fa-solid fa-flag"></i><span>' +
        esc(task.priority_name) +
        '</span></span>'
      );
    }

    var html = '<div class="dropdown cu-inline-dropdown">';
    html +=
      '<a href="#" class="cu-priority-chip dropdown-toggle" data-toggle="dropdown" style="color:' +
      esc(task.priority_color) +
      ';"><i class="fa-solid fa-flag"></i><span>' +
      esc(task.priority_name) +
      '</span></a>';
    html += '<ul class="dropdown-menu">';
    (cfg.priorities || []).forEach(function (p) {
      html +=
        '<li><a href="#" class="cu-quick-priority" data-task-id="' +
        task.id +
        '" data-priority-id="' +
        p.id +
        '"><i class="fa-solid fa-flag tw-mr-1.5" style="color:' +
        esc(p.color) +
        ';"></i>' +
        esc(p.name) +
        '</a></li>';
    });
    html += '</ul></div>';
    return html;
  }

  function renderStatusCell(task) {
    var badgeStyle = 'background:' + esc(task.status_color) + ';';
    if (!task.can_change_status) {
      return '<span class="cu-row-status-pill" style="' + badgeStyle + '">' + esc(task.status_name) + '</span>';
    }
    var html = '<div class="dropdown cu-inline-dropdown">';
    html +=
      '<a href="#" class="cu-row-status-pill dropdown-toggle" data-toggle="dropdown" style="' +
      badgeStyle +
      '"><span>' +
      esc(task.status_name) +
      '</span><i class="fa-solid fa-chevron-down"></i></a>';
    html += '<ul class="dropdown-menu">';
    (cfg.statuses || []).forEach(function (st) {
      if (parseInt(st.id, 10) !== task.status) {
        html +=
          '<li><a href="#" class="cu-quick-status" data-task-id="' +
          task.id +
          '" data-status-id="' +
          st.id +
          '"><span class="cu-status-dot tw-mr-1.5" style="background:' +
          esc(st.color) +
          ';"></span>' +
          esc(st.name) +
          '</a></li>';
      }
    });
    html += '</ul></div>';
    return html;
  }

  function renderDueDateCell(task) {
    var cls = 'cu-due-trigger' + (task.is_overdue ? ' is-overdue' : '') + (!task.duedate ? ' is-empty' : '');
    var label = task.duedate_formatted || (cfg.lang && cfg.lang.noDueDate) || 'Set date';
    if (!task.can_edit || task.status === parseInt(cfg.completeStatusId || 5, 10)) {
      return (
        '<span class="' +
        cls +
        '"><i class="fa-regular fa-calendar"></i><span>' +
        esc(task.duedate_formatted || '—') +
        '</span></span>'
      );
    }
    return (
      '<div class="cu-date-edit-wrap">' +
      '<button type="button" class="' +
      cls +
      ' cu-open-date-input"><i class="fa-regular fa-calendar"></i><span>' +
      esc(label) +
      '</span></button>' +
      '<input type="date" class="cu-inline-date-input hide" data-task-id="' +
      task.id +
      '" value="' +
      esc(task.duedate || '') +
      '" />' +
      '</div>'
    );
  }

  function renderTaskRow(task) {
    var completeId = parseInt(cfg.completeStatusId || 5, 10);
    var isComplete = task.status === completeId;
    var checked = !!state.selectedIds[task.id];
    var pct =
      task.total_checklist_items > 0
        ? Math.round((task.total_finished_checklist_items / task.total_checklist_items) * 100)
        : 0;

    var html = '<div class="cu-task-row' + (isComplete ? ' is-complete' : '') + '" data-task-id="' + task.id + '">';

    // Checkbox + complete circle + name
    html += '<div class="cu-cell cu-cell-name">';
    html +=
      '<label class="cu-row-checkbox"><input type="checkbox" class="cu-task-select" value="' +
      task.id +
      '"' +
      (checked ? ' checked' : '') +
      ' /><span></span></label>';

    if (task.can_change_status) {
      html +=
        '<button type="button" class="cu-check-btn' +
        (isComplete ? ' is-complete' : '') +
        ' cu-quick-complete" data-task-id="' +
        task.id +
        '" data-complete="' +
        (isComplete ? '1' : '0') +
        '" title="' +
        (isComplete ? 'Reopen task' : 'Complete task') +
        '"><i class="fa-solid fa-check"></i></button>';
    }

    html += '<div class="cu-name-stack">';
    html += '<div class="cu-name-line">';
    html +=
      '<a href="' +
      admin_url +
      'tasks/view/' +
      task.id +
      '" class="cu-task-link" onclick="init_task_modal(' +
      task.id +
      '); return false;">' +
      esc(task.name) +
      '</a>';
    if (task.can_edit) {
      html +=
        '<button type="button" class="cu-row-rename-btn" data-task-id="' +
        task.id +
        '" title="Rename inline"><i class="fa-regular fa-pen-to-square"></i></button>';
    }
    if (task.active_timer_id) {
      html += '<span class="cu-timer-running-badge" title="Timer running"><i class="fa-solid fa-stopwatch"></i></span>';
    }
    if (task.recurring) {
      html += '<span class="cu-recurring-badge" title="Recurring"><i class="fa-solid fa-repeat"></i></span>';
    }
    html += '</div>';

    if (task.rel_name || (task.tags && task.tags.length)) {
      html += '<div class="cu-name-sub">';
      if (task.rel_name) {
        html += '<a href="' + esc(task.rel_link) + '" class="cu-rel-pill">' + esc(task.rel_name) + '</a>';
      }
      if (task.tags && task.tags.length) {
        task.tags.slice(0, 3).forEach(function (tag) {
          html += '<span class="cu-tag-pill">' + esc(tag) + '</span>';
        });
      }
      html += '</div>';
    }
    html += '</div>';
    html += '</div>';

    // Assignees
    html += '<div class="cu-cell cu-cell-assignees">' + renderAssigneesCell(task) + '</div>';

    // Due Date
    html += '<div class="cu-cell cu-cell-due">' + renderDueDateCell(task) + '</div>';

    // Priority
    html += '<div class="cu-cell cu-cell-priority">' + renderPriorityCell(task) + '</div>';

    // Status
    html += '<div class="cu-cell cu-cell-status">' + renderStatusCell(task) + '</div>';

    // Subtasks / Meta
    html += '<div class="cu-cell cu-cell-subtasks">';
    if (task.total_checklist_items > 0) {
      html +=
        '<div class="cu-row-subtask-prog" title="' +
        esc(task.total_finished_checklist_items + '/' + task.total_checklist_items) +
        '">' +
        '<div class="cu-subtask-bar-track"><div class="cu-subtask-bar-fill" style="width:' +
        pct +
        '%"></div></div>' +
        '<span>' +
        task.total_finished_checklist_items +
        '/' +
        task.total_checklist_items +
        '</span></div>';
    }
    if (task.total_comments > 0) {
      html += '<span class="cu-meta-icon" title="Comments"><i class="fa-regular fa-comment"></i> ' + task.total_comments + '</span>';
    }
    if (task.total_files > 0) {
      html += '<span class="cu-meta-icon" title="Attachments"><i class="fa-solid fa-paperclip"></i> ' + task.total_files + '</span>';
    }
    html += '</div>';

    // Row actions (timer + modal edit + delete)
    html += '<div class="cu-cell cu-cell-actions">';
    if (!task.billed && task.current_user_is_assigned && !isComplete) {
      if (task.active_timer_id) {
        html +=
          '<button type="button" class="cu-action-btn is-danger" onclick="timer_action(this,' +
          task.id +
          ',' +
          task.active_timer_id +
          '); return false;" title="' +
          esc((cfg.lang && cfg.lang.stopTimer) || 'Stop timer') +
          '"><i class="fa-solid fa-stop"></i></button>';
      } else {
        html +=
          '<button type="button" class="cu-action-btn" onclick="timer_action(this,' +
          task.id +
          '); return false;" title="' +
          esc((cfg.lang && cfg.lang.startTimer) || 'Start timer') +
          '"><i class="fa-regular fa-clock"></i></button>';
      }
    }
    if (task.can_edit) {
      html +=
        '<button type="button" class="cu-action-btn" onclick="edit_task(' +
        task.id +
        '); return false;" title="' +
        esc((cfg.lang && cfg.lang.edit) || 'Edit') +
        '"><i class="fa-solid fa-sliders"></i></button>';
    }
    if (task.can_delete) {
      html +=
        '<a href="' +
        admin_url +
        'tasks/delete_task/' +
        task.id +
        '" class="cu-action-btn _delete task-delete" title="' +
        esc((cfg.lang && cfg.lang.delete) || 'Delete') +
        '"><i class="fa-regular fa-trash-can"></i></a>';
    }
    html += '</div>';

    html += '</div>';
    return html;
  }

  function renderGroup(group) {
    var isCollapsed = !!state.collapsedGroups[group.key];
    var count = (group.tasks || []).length;
    var statusAttr = group.status ? ' data-quick-status="' + esc(group.status) + '"' : '';
    var priorityAttr = group.priority ? ' data-quick-priority="' + esc(group.priority) + '"' : '';
    var assigneeAttr = group.assignee ? ' data-quick-assignee="' + esc(group.assignee) + '"' : '';

    var html = '<section class="cu-list-group' + (isCollapsed ? ' is-collapsed' : '') + '" data-group-key="' + esc(group.key) + '">';
    html += '<header class="cu-group-header">';
    html += '<div class="cu-group-header-left">';
    html +=
      '<button type="button" class="cu-group-toggle" data-group-key="' +
      esc(group.key) +
      '" aria-expanded="' +
      (!isCollapsed ? 'true' : 'false') +
      '"><i class="fa-solid fa-caret-' +
      (isCollapsed ? 'right' : 'down') +
      '"></i></button>';

    if (group.avatar) {
      html += '<img src="' + esc(group.avatar) + '" class="cu-group-avatar" alt="' + esc(group.label) + '" />';
    }

    html +=
      '<span class="cu-group-badge" style="background:' +
      esc(group.color || '#0057A3') +
      ';">' +
      esc(group.label) +
      '</span>';
    html += '<span class="cu-group-count">' + count + '</span>';
    if (cfg.canCreate) {
      html +=
        '<button type="button" class="cu-group-quick-trigger" title="Add task to this group"><i class="fa-solid fa-plus"></i></button>';
    }
    html += '</div>';

    if (!isCollapsed) {
      html += '<div class="cu-group-col-labels">';
      html += '<span class="cu-col-lbl cu-col-lbl-assignees">Assignee</span>';
      html += '<span class="cu-col-lbl cu-col-lbl-due">Due date</span>';
      html += '<span class="cu-col-lbl cu-col-lbl-priority">Priority</span>';
      html += '<span class="cu-col-lbl cu-col-lbl-status">Status</span>';
      html += '<span class="cu-col-lbl cu-col-lbl-subtasks">Progress</span>';
      html += '<span class="cu-col-lbl cu-col-lbl-actions"></span>';
      html += '</div>';
    }
    html += '</header>';

    html += '<div class="cu-group-body">';
    if (count === 0) {
      html += '<div class="cu-group-empty">No tasks in this group</div>';
    } else {
      group.tasks.forEach(function (t) {
        html += renderTaskRow(t);
      });
    }

    if (cfg.canCreate) {
      html +=
        '<div class="cu-group-add-row">' +
        '<button type="button" class="cu-inline-add-btn"><i class="fa-solid fa-plus"></i> <span>Add Task</span></button>' +
        '<form class="cu-inline-add-form hide"' +
        statusAttr +
        priorityAttr +
        assigneeAttr +
        '>' +
        '<input type="text" class="cu-inline-add-input" name="name" placeholder="Task name... (Enter to create, Esc to cancel)" autocomplete="off" />' +
        '<button type="submit" class="btn btn-primary btn-xs">Save</button>' +
        '<button type="button" class="btn btn-default btn-xs cu-inline-add-cancel">Cancel</button>' +
        '</form>' +
        '</div>';
    }
    html += '</div>';
    html += '</section>';
    return html;
  }

  function loadClickupList() {
    var $root = $('#clickup-list-root');
    if (!$root.length) return;

    state.isRefreshing = true;
    $.getJSON(admin_url + 'tasks/clickup_list', {
      group_by: state.groupBy,
      sort_by: state.sortBy,
      sort_dir: state.sortDir,
      search: state.search,
      status: state.status,
      priority: state.priority,
      assignee: state.assignee,
      my_tasks: state.myTasks ? '1' : '0',
      hide_completed: state.hideCompleted ? '1' : '0',
      project_id: cfg.projectId || '',
    })
      .done(function (res) {
        updateSummaryStrip(res.summary);
        var groups = res.groups || [];
        if (!groups.length) {
          $root.html('<div class="cu-empty-board"><i class="fa-regular fa-circle-check"></i><p>' + esc((cfg.lang && cfg.lang.noTasks) || 'No tasks found') + '</p></div>');
        } else {
          var out = '';
          groups.forEach(function (g) {
            out += renderGroup(g);
          });
          $root.html(out);
          $root.find('[data-toggle="tooltip"]').tooltip({ container: 'body' });
        }
        updateBulkBar();
      })
      .always(function () {
        state.isRefreshing = false;
      });
  }

  function syncKanbanFilters() {
    var $params = $('#kanban-params');
    if (!$params.length) return;

    var setHidden = function (name, val) {
      var $el = $params.find('input[name="' + name + '"]');
      if (!$el.length) {
        $el = $('<input>', { type: 'hidden', name: name }).appendTo($params);
      }
      $el.val(val || '');
    };

    setHidden('search', state.search);
    setHidden('priority', state.priority);
    setHidden('assignee', state.assignee);
    setHidden('my_tasks', state.myTasks ? '1' : '');
    setHidden('status_filter', state.status);
  }

  function loadBoard() {
    syncKanbanFilters();
    if (typeof tasks_kanban === 'function') {
      tasks_kanban();
    }
  }

  function initOrRefreshCalendar() {
    var el = document.getElementById('clickup-calendar');
    if (!el || typeof FullCalendar === 'undefined') return;

    if (state.calendar) {
      state.calendar.refetchEvents();
      return;
    }

    state.calendar = new FullCalendar.Calendar(el, {
      initialView: 'dayGridMonth',
      height: 'auto',
      headerToolbar: {
        left: 'prev,next today',
        center: 'title',
        right: 'dayGridMonth,dayGridWeek,listWeek',
      },
      editable: !!cfg.canEdit,
      dayMaxEvents: 4,
      events: function (info, successCallback, failureCallback) {
        $.getJSON(admin_url + 'tasks/calendar_events', {
          start: info.startStr,
          end: info.endStr,
          search: state.search,
          status: state.status,
          priority: state.priority,
          assignee: state.assignee,
          my_tasks: state.myTasks ? '1' : '0',
          hide_completed: state.hideCompleted ? '1' : '0',
          project_id: cfg.projectId || '',
        })
          .done(successCallback)
          .fail(failureCallback);
      },
      eventClick: function (info) {
        info.jsEvent.preventDefault();
        if (typeof init_task_modal === 'function') {
          init_task_modal(info.event.id);
        }
      },
      dateClick: function (info) {
        if (cfg.canCreate && typeof new_task === 'function') {
          var url = admin_url + 'tasks/task?start_date=' + encodeURIComponent(info.dateStr);
          if (cfg.projectId) {
            url += '&rel_id=' + cfg.projectId + '&rel_type=project';
          }
          new_task(url);
        }
      },
      eventDrop: function (info) {
        if (!cfg.canEdit) {
          info.revert();
          return;
        }
        var payload = {};
        if (info.event.endStr) {
          var endParts = info.event.endStr.slice(0, 10).split('-').map(Number);
          var endDate = new Date(Date.UTC(endParts[0], endParts[1] - 1, endParts[2] - 1));
          payload.startdate = info.event.startStr.slice(0, 10);
          payload.duedate = endDate.toISOString().slice(0, 10);
        } else {
          payload.duedate = info.event.startStr.slice(0, 10);
        }
        $.post(
          admin_url + 'tasks/quick_update/' + info.event.id,
          withCsrf(payload)
        )
          .done(function () {
            alert_float('success', 'Task due date updated');
          })
          .fail(function () {
            info.revert();
          });
      },
    });
    state.calendar.render();
  }

  function refreshActiveView() {
    if (state.viewMode === 'list') {
      loadClickupList();
    } else if (state.viewMode === 'board') {
      loadBoard();
    } else if (state.viewMode === 'calendar') {
      initOrRefreshCalendar();
    }
  }

  window.clickupRefreshTasks = refreshActiveView;

  function updateBulkBar() {
    var ids = Object.keys(state.selectedIds).filter(function (id) {
      return state.selectedIds[id];
    });
    var $bar = $('#cu-bulk-bar');
    if (!$bar.length) return;
    $('#cu-bulk-selected-num').text(ids.length);
    $bar.toggleClass('hide', ids.length === 0);
  }

  function runBulkAction(payload) {
    var ids = Object.keys(state.selectedIds).filter(function (id) {
      return state.selectedIds[id];
    });
    if (!ids.length) return;

    var data = withCsrf($.extend({ ids: ids }, payload));
    $.post(admin_url + 'tasks/bulk_action', data).done(function () {
      state.selectedIds = {};
      updateBulkBar();
      refreshActiveView();
    });
  }

  $(function () {
    syncToolbarUI();

    if (state.viewMode === 'list') {
      loadClickupList();
    } else if (state.viewMode === 'board') {
      loadBoard();
    } else if (state.viewMode === 'calendar') {
      initOrRefreshCalendar();
    }

    // Search debounce
    var searchTimer = null;
    $(document).on('input', '#cu-task-search', function () {
      state.search = $.trim($(this).val());
      syncToolbarUI();
      clearTimeout(searchTimer);
      searchTimer = setTimeout(refreshActiveView, 220);
    });

    // Group-by & Sort
    $(document).on('change', '#cu-group-by', function () {
      state.groupBy = $(this).val();
      sessionStorage.setItem('cu_tasks_group_by', state.groupBy);
      loadClickupList();
    });

    $(document).on('change', '#cu-sort-by', function () {
      state.sortBy = $(this).val();
      sessionStorage.setItem('cu_tasks_sort_by', state.sortBy);
      loadClickupList();
    });

    // Filters
    $(document).on('click', '#cu-filter-my-tasks', function () {
      state.myTasks = !state.myTasks;
      syncToolbarUI();
      refreshActiveView();
    });

    $(document).on('click', '#cu-filter-hide-completed', function () {
      state.hideCompleted = !state.hideCompleted;
      sessionStorage.setItem('cu_tasks_hide_completed', state.hideCompleted ? '1' : '0');
      syncToolbarUI();
      refreshActiveView();
    });

    $(document).on('change', '#cu-filter-priority', function () {
      state.priority = $(this).val();
      syncToolbarUI();
      refreshActiveView();
    });

    $(document).on('change', '#cu-filter-assignee', function () {
      state.assignee = $(this).val();
      syncToolbarUI();
      refreshActiveView();
    });

    $(document).on('click', '#cu-status-strip .cu-status-chip', function () {
      state.status = String($(this).data('status-filter') || '');
      syncToolbarUI();
      refreshActiveView();
    });

    $(document).on('click', '#cu-clear-filters', function () {
      state.search = '';
      state.status = '';
      state.priority = '';
      state.assignee = '';
      state.myTasks = false;
      state.hideCompleted = false;
      $('#cu-task-search').val('');
      sessionStorage.setItem('cu_tasks_hide_completed', '0');
      syncToolbarUI();
      refreshActiveView();
    });

    // Collapse/expand groups
    $(document).on('click', '.cu-group-toggle', function () {
      var key = String($(this).data('group-key'));
      state.collapsedGroups[key] = !state.collapsedGroups[key];
      sessionStorage.setItem('cu_tasks_collapsed', JSON.stringify(state.collapsedGroups));
      loadClickupList();
    });

    // Inline quick-add in List groups
    $(document).on('click', '.cu-inline-add-btn, .cu-group-quick-trigger', function () {
      var $group = $(this).closest('.cu-list-group');
      $group.removeClass('is-collapsed');
      $group.find('.cu-inline-add-btn').addClass('hide');
      var $form = $group.find('.cu-inline-add-form').removeClass('hide');
      $form.find('.cu-inline-add-input').focus();
    });

    $(document).on('click', '.cu-inline-add-cancel', function () {
      var $group = $(this).closest('.cu-list-group');
      $group.find('.cu-inline-add-form').addClass('hide')[0].reset();
      $group.find('.cu-inline-add-btn').removeClass('hide');
    });

    $(document).on('submit', '.cu-inline-add-form', function (e) {
      e.preventDefault();
      var $form = $(this);
      var name = $.trim($form.find('.cu-inline-add-input').val());
      if (!name) return;

      var payload = {
        name: name,
        status: $form.data('quick-status') || '',
        priority: $form.data('quick-priority') || '',
        assignee: $form.data('quick-assignee') || '',
        project_id: cfg.projectId || '',
      };

      $form.find('button[type="submit"]').prop('disabled', true);
      $.post(admin_url + 'tasks/quick_create', withCsrf(payload))
        .done(function (res) {
          if (res && res.success) {
            alert_float('success', res.message);
            loadClickupList();
          } else {
            alert_float('warning', (res && res.message) || 'Could not create task');
          }
        })
        .always(function () {
          $form.find('button[type="submit"]').prop('disabled', false);
        });
    });

    $(document).on('keydown', '.cu-inline-add-input', function (e) {
      if (e.key === 'Escape') {
        $(this).closest('.cu-inline-add-form').find('.cu-inline-add-cancel').click();
      }
    });

    // Inline quick-add in Board columns
    $(document).on('click', '[data-cu-board-add-trigger]', function () {
      var statusId = $(this).data('cu-board-add-trigger');
      var $col = $('.cu-board-col[data-col-status-id="' + statusId + '"]');
      $col.find('.cu-board-add-btn').addClass('hide');
      var $form = $col.find('.cu-board-quick-form').removeClass('hide');
      $form.find('.cu-board-quick-input').focus();
    });

    $(document).on('click', '.cu-board-quick-cancel', function () {
      var $col = $(this).closest('.cu-board-col');
      $col.find('.cu-board-quick-form').addClass('hide')[0].reset();
      $col.find('.cu-board-add-btn').removeClass('hide');
    });

    $(document).on('submit', '.cu-board-quick-form', function (e) {
      e.preventDefault();
      var $form = $(this);
      var statusId = $form.data('cu-board-quick-form');
      var name = $.trim($form.find('.cu-board-quick-input').val());
      if (!name) return;

      $form.find('button[type="submit"]').prop('disabled', true);
      $.post(
        admin_url + 'tasks/quick_create',
        withCsrf({
          name: name,
          status: statusId,
          priority: state.priority || 2,
          assignee: state.assignee && state.assignee !== 'unassigned' ? state.assignee : '',
          project_id: cfg.projectId || '',
        })
      )
        .done(function (res) {
          if (res && res.success) {
            alert_float('success', res.message);
            loadBoard();
          }
        })
        .always(function () {
          $form.find('button[type="submit"]').prop('disabled', false);
        });
    });

    // Inline List row quick actions
    $(document).on('click', '.cu-quick-complete', function (e) {
      e.preventDefault();
      var id = $(this).data('task-id');
      var done = String($(this).data('complete')) === '1';
      if (done) {
        unmark_complete(id);
      } else {
        mark_complete(id);
      }
    });

    $(document).on('click', '.cu-quick-status', function (e) {
      e.preventDefault();
      task_mark_as($(this).data('status-id'), $(this).data('task-id'));
    });

    $(document).on('click', '.cu-quick-priority', function (e) {
      e.preventDefault();
      task_change_priority($(this).data('priority-id'), $(this).data('task-id'));
    });

    $(document).on('click', '.cu-toggle-assignee', function (e) {
      e.preventDefault();
      e.stopPropagation();
      var taskId = $(this).data('task-id');
      var staffId = $(this).data('staff-id');
      $.post(admin_url + 'tasks/quick_update/' + taskId, withCsrf({ toggle_assignee: staffId }))
        .done(function () {
          loadClickupList();
        })
        .fail(function (xhr) {
          var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Could not update assignee';
          alert_float('warning', msg);
        });
    });

    // Inline due date trigger -> native date picker
    $(document).on('click', '.cu-open-date-input', function (e) {
      e.preventDefault();
      var $wrap = $(this).closest('.cu-date-edit-wrap');
      $(this).addClass('hide');
      var $input = $wrap.find('.cu-inline-date-input').removeClass('hide').focus();
      if ($input[0] && typeof $input[0].showPicker === 'function') {
        try {
          $input[0].showPicker();
        } catch (err) {}
      }
    });

    $(document).on('change blur', '.cu-inline-date-input', function (e) {
      var $input = $(this);
      var $wrap = $input.closest('.cu-date-edit-wrap');
      if (e.type === 'blur') {
        $input.addClass('hide');
        $wrap.find('.cu-open-date-input').removeClass('hide');
        return;
      }
      var taskId = $input.data('task-id');
      var val = $input.val();
      $.post(admin_url + 'tasks/quick_update/' + taskId, withCsrf({ duedate: val }))
        .done(function () {
          loadClickupList();
        })
        .fail(function () {
          $input.addClass('hide');
          $wrap.find('.cu-open-date-input').removeClass('hide');
          alert_float('warning', 'Could not update due date');
        });
    });

    // Inline task rename in List view
    $(document).on('click', '.cu-row-rename-btn', function (e) {
      e.preventDefault();
      var $btn = $(this);
      var taskId = $btn.data('task-id');
      var $link = $btn.siblings('.cu-task-link');
      var currentName = $.trim($link.text());
      var $input = $('<input>', {
        type: 'text',
        class: 'cu-row-rename-input',
        value: currentName,
      });
      $link.addClass('hide');
      $btn.addClass('hide');
      $link.after($input);
      $input.focus().select();

      var commit = function () {
        var nextName = $.trim($input.val());
        $input.remove();
        $link.removeClass('hide');
        $btn.removeClass('hide');
        if (!nextName || nextName === currentName) return;
        $link.text(nextName);
        $.post(admin_url + 'tasks/quick_update/' + taskId, withCsrf({ name: nextName }));
      };

      $input
        .on('blur', commit)
        .on('keydown', function (ev) {
          if (ev.key === 'Enter') {
            ev.preventDefault();
            $input.blur();
          } else if (ev.key === 'Escape') {
            $input.off('blur').remove();
            $link.removeClass('hide');
            $btn.removeClass('hide');
          }
        });
    });

    // Bulk selection & actions
    $(document).on('change', '.cu-task-select', function () {
      state.selectedIds[$(this).val()] = $(this).prop('checked');
      updateBulkBar();
    });

    $(document).on('click', '#cu-bulk-clear', function () {
      state.selectedIds = {};
      $('.cu-task-select').prop('checked', false);
      updateBulkBar();
    });

    $(document).on('change', '#cu-bulk-status', function () {
      var val = $(this).val();
      if (!val) return;
      $(this).val('');
      runBulkAction({ status: val });
    });

    $(document).on('change', '#cu-bulk-priority', function () {
      var val = $(this).val();
      if (!val) return;
      $(this).val('');
      runBulkAction({ priority: val });
    });

    $(document).on('click', '#cu-bulk-delete', function () {
      if (confirm((cfg.lang && cfg.lang.confirmDelete) || 'Are you sure?')) {
        runBulkAction({ mass_delete: true });
      }
    });

    // Keep ClickUp List / Calendar / Board in sync when Perfex modal mutates a task
    $(document).ajaxComplete(function (event, xhr, settings) {
      if (state.isRefreshing || !settings || !settings.url) return;
      var url = settings.url;
      if (
        url.indexOf('tasks/mark_as') !== -1 ||
        url.indexOf('tasks/unmark_complete') !== -1 ||
        url.indexOf('tasks/change_priority') !== -1 ||
        url.indexOf('tasks/add_task_assignees') !== -1 ||
        url.indexOf('tasks/remove_assignee') !== -1 ||
        url.indexOf('tasks/task_single_inline_update') !== -1 ||
        url.indexOf('tasks/timer_tracking') !== -1 ||
        url.indexOf('tasks/checkbox_action') !== -1 ||
        url.indexOf('tasks/add_checklist_item') !== -1 ||
        url.indexOf('tasks/delete_checklist_item') !== -1 ||
        url.indexOf('tasks/add_task_comment') !== -1 ||
        (url.indexOf('tasks/task') !== -1 && (settings.type || '').toUpperCase() === 'POST')
      ) {
        if (state.viewMode === 'list') {
          loadClickupList();
        } else if (state.viewMode === 'calendar') {
          initOrRefreshCalendar();
        } else if (state.viewMode === 'board' && url.indexOf('tasks/mark_as') === -1) {
          // Board already reloads on drag/mark_as via main.js; refresh on modal priority/comment/checklist edits
          if (
            url.indexOf('tasks/change_priority') !== -1 ||
            url.indexOf('tasks/add_task_assignees') !== -1 ||
            url.indexOf('tasks/remove_assignee') !== -1 ||
            url.indexOf('tasks/task_single_inline_update') !== -1
          ) {
            loadBoard();
          }
        }
      }
    });
  });
})(jQuery);
