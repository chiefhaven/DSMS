<div class="dropdown d-inline-block">
  <button type="button" class="btn btn-sm btn-primary rounded-pill px-3 text-nowrap"
          data-bs-toggle="dropdown" aria-expanded="false">
    <i class="fa fa-angle-down me-1" aria-hidden="true"></i> Actions
  </button>
  <div class="dropdown-menu dropdown-menu-end shadow-sm border-0">
    <a class="dropdown-item" href="{{ route('courses.show', $course->id) }}">
      <i class="fa fa-eye me-2 text-info" aria-hidden="true"></i>View
    </a>
    @can('edit courses')
      <button type="button" class="dropdown-item edit-course"
              data-course-id="{{ $course->id }}"
              data-course-name="{{ $course->name }}"
              data-course-code="{{ $course->class }}"
              data-course-description="{{ $course->short_description }}"
              data-course-price="{{ $course->price }}">
        <i class="fa fa-edit me-2 text-warning" aria-hidden="true"></i>Edit
      </button>
    @endcan
    @can('delete courses')
      <div class="dropdown-divider"></div>
      <form method="POST" action="{{ route('courses.destroy', $course->id) }}">
        @csrf
        @method('DELETE')
        <button class="dropdown-item text-danger delete-confirm" type="submit"
                data-course-name="{{ $course->name }}">
          <i class="fa fa-trash me-2" aria-hidden="true"></i>Delete
        </button>
      </form>
    @endcan
  </div>
</div>
