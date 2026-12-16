import { createApp } from 'vue/dist/vue.esm-bundler.js';

const tableSelectors = [
  '.js-dataTable-full',
  '.js-dataTable-buttons',
];

function initDataTables() {
  jQuery.extend(jQuery.fn.dataTable.ext.classes, {
    sWrapper: 'dataTables_wrapper dt-bootstrap5',
    sFilterInput: 'form-control',
    sLengthSelect: 'form-select',
  });

  jQuery.extend(true, jQuery.fn.dataTable.defaults, {
    language: {
      lengthMenu: '_MENU_',
      search: '_INPUT_',
      searchPlaceholder: 'Search..',
      info: 'Page <strong>_PAGE_</strong> of <strong>_PAGES_</strong>',
      paginate: {
        first: '<i class="fa fa-angle-double-left"></i>',
        previous: '<i class="fa fa-angle-left"></i>',
        next: '<i class="fa fa-angle-right"></i>',
        last: '<i class="fa fa-angle-double-right"></i>',
      },
    },
  });

  jQuery.extend(true, jQuery.fn.DataTable.Buttons.defaults, {
    dom: {
      button: {
        className: 'btn btn-sm btn-primary',
      },
    },
  });

  jQuery(tableSelectors[0]).DataTable({
    pageLength: 5,
    lengthMenu: [[5, 10, 20], [5, 10, 20]],
    autoWidth: false,
  });

  jQuery(tableSelectors[1]).DataTable({
    pageLength: 5,
    lengthMenu: [[5, 10, 20], [5, 10, 20]],
    autoWidth: false,
    buttons: ['copy', 'csv', 'excel', 'pdf', 'print'],
    dom: "<'row'<'col-sm-12'<'text-center bg-body-light py-2 mb-2'B>>>" +
      "<'row'<'col-sm-12 col-md-6'l><'col-sm-12 col-md-6'f>><'row'<'col-sm-12'tr>><'row'<'col-sm-12 col-md-5'i><'col-sm-12 col-md-7'p>>",
  });
}

function destroyDataTables() {
  tableSelectors.forEach((selector) => {
    if (jQuery.fn.DataTable.isDataTable(selector)) {
      jQuery(selector).DataTable().destroy();
    }
  });
}

const root = document.querySelector('#datatables-vue-app');

if (root) {
  createApp({
    mounted() {
      initDataTables();
    },
    beforeUnmount() {
      destroyDataTables();
    },
  }).mount(root);
}
