@extends('layouts.backend')

@section('content')
  <!-- Hero -->
  <div class="bg-body-light">
    <div class="content content-full" id="courses-app">
      <div class="d-flex flex-sm-row justify-content-sm-between align-items-sm-center">
        <h1 class="flex-grow-1 fs-3 fw-semibold my-2 my-sm-3">Courses</h1>
        @can('create courses')
          <x-actions-dropdown>
            <a href="{{ route('courses.create') }}" class="dropdown-item">
              <i class="fa fa-fw fa-plus me-1"></i> Add Course
            </a>
          </x-actions-dropdown>
        @endcan
      </div>
    </div>
  </div>

  <div class="content content-full">
    @if(Session::has('message'))
      <div class="alert alert-info">
        {{Session::get('message')}}
      </div>
    @endif
    @if ($errors->any())
      <div class="alert alert-danger">
          <ul>
              @foreach ($errors->all() as $error)
                  <li>{{ $error }}</li>
              @endforeach
          </ul>
      </div>
    @endif
      <div class="block-content">
      <div class="row">
        @foreach ($courses as $course)
        <div class="col-md-6 col-xl-3 mb-4">
            <div class="block block-rounded block-link-shadow h-100 d-flex flex-column">
                <!-- Icon/Header -->
                <div class="block-content text-center py-4">
                    <i class="fa fa-book fa-2x text-primary"></i>
                </div>

                <!-- Course Info -->
                <div class="block-content text-center border-top border-bottom pb-3">
                    <h5 class="mb-1 fw-bold">{{ $course->name }}</h5>
                    <p class="text-muted small mb-2">
                        {{ $course->short_description }}
                    </p>
                    <span class="badge bg-success me-1 m-1">
                        {{ $course->practical_count }} Practicals
                    </span>
                    <span class="badge bg-info">
                        {{ $course->theory_count }} Theories
                    </span>
                </div>

                <!-- Students Stats -->
                <div class="block-content py-3">
                    <div class="d-flex justify-content-between text-center">
                        <div class="flex-fill">
                            <small class="text-muted d-block">Active</small>
                            <span class="fw-bold text-success fs-5">
                                {{ $course->active_students_count ?? $course->student()->where('status','!=','Finished')->count() }}
                            </span>
                        </div>

                        <div class="flex-fill border-start">
                            <small class="text-muted d-block">Total</small>
                            <span class="fw-bold text-dark fs-5">
                                {{ $course->total_students_count ?? $course->student()->count() }}
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Actions -->
                <div class="block-content mt-auto text-center mb-2">
                    <div class="dropdown">
                        <button class="btn btn-sm btn-primary px-4" data-bs-toggle="dropdown">
                            <i class="fa fa-angle-down me-1" aria-hidden="true"></i> Actions
                        </button>

                        <div class="dropdown-menu dropdown-menu-end shadow-sm border-0">
                            <a class="dropdown-item" href="{{ route('courses.show', $course->id) }}">
                                <i class="fa fa-eye me-2 text-info"></i> View
                            </a>

                            @can('edit courses')
                            <a class="dropdown-item" href="{{ route('courses.edit', $course->id) }}">
                                <i class="fa fa-edit me-2 text-warning"></i> Edit
                            </a>
                            @endcan

                            @can('delete courses')
                            <div class="dropdown-divider"></div>

                            <form method="POST" action="{{ route('courses.destroy', $course->id) }}">
                                @csrf
                                @method('DELETE')
                                <button class="dropdown-item text-danger delete-confirm"
                                    @click.prevent="confirmDelete">
                                    <i class="fa fa-trash me-2"></i> Delete
                                </button>
                            </form>
                            @endcan
                        </div>
                    </div>
                </div>

            </div>
        </div>
        @endforeach
      </div>

      </div>
    </div>
  <!-- END Hero -->

@endsection

@push('scripts')
<script>
    createApp({
        setup() {
            const confirmDelete = (event) => {
                const form = event.currentTarget.closest('form');

                swal({
                    title: 'Delete course',
                    text: 'Are you sure you want to delete course',
                    icon: 'warning',
                    buttons: ['Cancel', 'Yes!'],
                }).then((isConfirm) => {
                    if (isConfirm) {
                        form.submit();
                    }
                });
            };

            return { confirmDelete };
        }
    }).mount('#courses-app');
</script>
@endpush
