@extends('layouts.backend')

@section('content')
<div id="courses-app">
  <div class="bg-body-light">
    <div class="content content-full">
      <div class="d-flex flex-sm-row justify-content-sm-between align-items-sm-center">
        <h1 class="flex-grow-1 fs-3 fw-semibold my-2 my-sm-3">Courses</h1>
        @can('create courses')
          <x-actions-dropdown>
            <button type="button" class="dropdown-item" v-on:click="openAddCourse">
              <i class="fa fa-fw fa-plus me-1"></i> Add Course
            </button>
          </x-actions-dropdown>
        @endcan
      </div>
    </div>
  </div>

  <div class="content content-full">
    <div class="block block-rounded">
      <div class="block-header block-header-default">
        <h2 class="block-title" id="courses-table-title">All courses</h2>
      </div>
      <div class="block-content block-content-full fs-sm">
        <div class="table-responsive">
          <div id="courses-table-error" class="alert alert-danger d-none" role="alert"></div>
          <table id="courses-table" class="table table-striped table-hover align-middle w-100 fs-sm" aria-labelledby="courses-table-title">
            <thead>
              <tr>
                <th scope="col">Actions</th>
                <th scope="col">Course</th>
                <th scope="col">Class</th>
                <th scope="col">Description</th>
                <th scope="col">Price</th>
                <th scope="col">Theories</th>
                <th scope="col">Practicals</th>
                <th scope="col">Active students</th>
                <th scope="col">Total students</th>
              </tr>
            </thead>
            <tbody></tbody>
          </table>
        </div>
      </div>

      @if (auth()->user()->can('create courses') || auth()->user()->can('edit courses'))
        <div class="modal fade" id="courseFormModal" tabindex="-1" aria-labelledby="courseFormModalTitle" aria-hidden="true">
          <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg rounded-3">
              <div class="modal-header bg-primary-dark p-3 border-0">
                <h5 class="modal-title text-white fw-bold" id="courseFormModalTitle"
                    v-text="formMode === 'edit' ? 'Edit course' : 'Add course'"></h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
              </div>
              <form id="courseForm" v-on:submit.prevent="saveCourse">
                <div class="modal-body p-4">
                  <div class="form-floating mb-3">
                    <input type="text" class="form-control" :class="{ 'is-invalid': formErrors.course_name }" id="courseFormName"
                           v-model="courseForm.course_name" placeholder="Course name" required>
                    <label for="courseFormName">Course name</label>
                    <div class="invalid-feedback" v-if="formErrors.course_name" v-text="formErrors.course_name[0]"></div>
                  </div>
                  <div class="form-floating mb-3">
                    <select class="form-select" :class="{ 'is-invalid': formErrors.course_code }"
                            id="courseFormCode" v-model="courseForm.course_code" required>
                      <option value="" disabled>Select code...</option>
                      <option value="B">B</option>
                      <option value="C1">C1</option>
                    </select>
                    <label for="courseFormCode">Course class</label>
                    <div class="invalid-feedback" v-if="formErrors.course_code" v-text="formErrors.course_code[0]"></div>
                  </div>
                  <div class="form-floating mb-3">
                    <textarea class="form-control" :class="{ 'is-invalid': formErrors.course_description }"
                              id="courseFormDescription"
                              v-model="courseForm.course_description" placeholder="Course description"
                              style="height: 110px" required></textarea>
                    <label for="courseFormDescription">Description</label>
                    <div class="invalid-feedback" v-if="formErrors.course_description" v-text="formErrors.course_description[0]"></div>
                  </div>
                  <div class="form-floating">
                    <input type="number" min="0" step="0.01" class="form-control"
                           :class="{ 'is-invalid': formErrors.course_price }" id="courseFormPrice"
                           v-model="courseForm.course_price" placeholder="Course price" required>
                    <label for="courseFormPrice">Price</label>
                    <div class="invalid-feedback" v-if="formErrors.course_price" v-text="formErrors.course_price[0]"></div>
                  </div>
                </div>
                <div class="modal-footer border-0 pt-0 px-4 pb-4">
                  <button type="button" class="btn btn-alt-secondary" data-bs-dismiss="modal">Cancel</button>
                  <button type="submit" class="btn btn-primary" :disabled="saving">
                    <span v-text="saving ? 'Saving...' : (formMode === 'edit' ? 'Update course' : 'Add course')"></span>
                  </button>
                </div>
              </form>
            </div>
          </div>
        </div>
      @endif

    </div>
  </div>
</div>

@endsection

@push('scripts')
<script>
(() => {
  const { reactive, ref, onMounted, onUnmounted } = Vue;

  Vue.createApp({
    setup() {
      const courseForm = reactive({
        course_id: '',
        course_name: '',
        course_code: '',
        course_description: '',
        course_price: ''
      });
      const formMode = ref('create');
      const formErrors = ref({});
      const saving = ref(false);
      let dataTable = null;
      let tableElement = null;
      let modalElement = null;
      const csrfToken = @json(csrf_token());
      const flashMessage = @json(session('message'));

      const toast = (message, icon = 'success') => {
        Swal.fire({
          toast: true,
          position: 'top-end',
          icon,
          title: message,
          showConfirmButton: false,
          timer: 5000,
          timerProgressBar: true
        });
      };

      const clearErrors = () => {
        formErrors.value = {};
      };

      const resetCourseForm = () => {
        Object.assign(courseForm, {
          course_id: '',
          course_name: '',
          course_code: '',
          course_description: '',
          course_price: ''
        });
        formMode.value = 'create';
        clearErrors();
      };

      const openAddCourse = () => {
        resetCourseForm();
        bootstrap.Modal.getOrCreateInstance(modalElement).show();
      };

      const openEditCourse = (course) => {
        clearErrors();
        Object.assign(courseForm, {
          course_id: course.id,
          course_name: course.name,
          course_code: course.courseCode,
          course_description: course.description,
          course_price: course.price
        });
        formMode.value = 'edit';
        bootstrap.Modal.getOrCreateInstance(modalElement).show();
      };

      const saveCourse = async () => {
        clearErrors();
        saving.value = true;
        const payload = {
          course_name: courseForm.course_name,
          course_code: courseForm.course_code,
          course_description: courseForm.course_description,
          course_price: courseForm.course_price
        };
        const requestConfig = {
          headers: {
            Accept: 'application/json',
            'X-CSRF-TOKEN': csrfToken
          }
        };

        try {
          const response = formMode.value === 'edit'
            ? await axios.put(@json(route('update-courses')), { ...payload, course_id: courseForm.course_id }, requestConfig)
            : await axios.post(@json(route('editcourse')), payload, requestConfig);

          toast(response.data.message);
          bootstrap.Modal.getOrCreateInstance(modalElement).hide();
          resetCourseForm();
          dataTable.ajax.reload(null, false);
        } catch (error) {
          if (error.response?.status === 422) {
            formErrors.value = error.response.data.errors || {};
            const fieldNames = ['course_name', 'course_code', 'course_description', 'course_price'];
            const generalErrors = Object.entries(formErrors.value)
              .filter(([field]) => !fieldNames.includes(field))
              .flatMap(([, messages]) => messages);
            if (generalErrors.length) toast(generalErrors.join(' '), 'error');
          } else {
            toast(error.response?.data?.message || 'Unable to save the course. Please try again.', 'error');
          }
        } finally {
          saving.value = false;
        }
      };

      const handleDelete = function (event) {
        event.preventDefault();
        const form = this.closest('form');
        swal({
          title: 'Delete course',
          text: `Are you sure you want to delete ${this.dataset.courseName}?`,
          icon: 'warning',
          buttons: ['Cancel', 'Yes!']
        }).then((isConfirm) => {
          if (isConfirm) form.submit();
        });
      };

      onMounted(() => {
        modalElement = document.getElementById('courseFormModal');
        if (flashMessage) toast(flashMessage);
        tableElement = $('#courses-table');
        dataTable = tableElement.DataTable({
          serverSide: true,
          processing: true,
          ajax: {
            url: @json(route('courses.index')),
            error: function (xhr) {
              $('#courses-table_processing').hide();
              $('#courses-table-error')
                .removeClass('d-none')
                .text(xhr.status === 401 || xhr.status === 403
                  ? 'Session expired or access denied. Reload the page.'
                  : 'Unable to load courses. Reload the page to try again.');
            },
            beforeSend: function () {
              $('#courses-table-error').addClass('d-none').text('');
            }
          },
          columns: [
            { data: 'actions', name: 'actions', orderable: false, searchable: false, className: 'text-nowrap' },
            { data: 'name', name: 'name' },
            { data: 'class', name: 'class', className: 'text-nowrap' },
            { data: 'short_description', name: 'short_description' },
            { data: 'price', name: 'price', className: 'text-nowrap' },
            { data: 'theory_count', name: 'theory_count', searchable: false },
            { data: 'practical_count', name: 'practical_count', searchable: false },
            { data: 'active_students_count', name: 'active_students_count', searchable: false },
            { data: 'total_students_count', name: 'total_students_count', searchable: false }
          ],
          pageLength: 10,
          lengthMenu: [10, 25, 50, 100],
          scrollX: true,
          scrollCollapse: true,
          pagingType: 'simple_numbers',
          order: [[1, 'asc']],
          language: {
            emptyTable: 'No courses yet',
            zeroRecords: 'No matching courses'
          }
        });

        tableElement.on('click', '.edit-course', function () {
          openEditCourse({
            id: this.dataset.courseId,
            name: this.dataset.courseName,
            courseCode: this.dataset.courseCode,
            description: this.dataset.courseDescription,
            price: this.dataset.coursePrice
          });
        });
        tableElement.on('click', '.delete-confirm', handleDelete);
      });

      onUnmounted(() => {
        if (!tableElement) return;
        tableElement.off('click', '.edit-course');
        tableElement.off('click', '.delete-confirm', handleDelete);
        if ($.fn.DataTable.isDataTable('#courses-table')) {
          tableElement.DataTable().destroy();
        }
      });

      return {
        courseForm,
        formErrors,
        formMode,
        openAddCourse,
        saving,
        saveCourse
      };
    }
  }).mount('#courses-app');
})();
</script>
@endpush
