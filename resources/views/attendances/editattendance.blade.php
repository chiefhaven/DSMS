    @extends('layouts.backend')

@section('content')
  <!-- Hero -->
  <div class="bg-body-light">
    <div class="content content-full">
      <div class="d-flex flex-sm-row justify-content-sm-between align-attendances-sm-center">
        <h1 class="flex-grow-1 fs-3 fw-semibold my-2 my-sm-3">Edit Attendance</h1>
        <nav class="flex-shrink-0 my-2 my-sm-0 ms-sm-3" aria-label="breadcrumb">
          <ol class="breadcrumb">

          </ol>
        </nav>
      </div>
    </div>
  </div>

  <div class="content content-full">
    @if(Session::has('message'))
    <div class="alert alert-success">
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
    <div class="block block-rounded block-bordered">
          <div class="block-content">
          <div class="row">
          <form class="mb-5" action="{{ route('attendances.update', $attendance->id) }}" method="post" onsubmit="return true;">
            @csrf
            @method('PUT')
            <input type="text" name="attendance_id" id="attendance_id" value="{{$attendance->id}}" hidden>
            <div class="form-floating mb-4">
              <input type="datetime-local" class="date form-control" id="date" name="date" value="{{$attendance->attendance_date}}">
              <label class="form-label" for="example-school-name-input-floating">Date</label>
            </div>
            <div class="form-floating mb-4">
              <input class="form-control" id="student" name="student" type="text" value="{{$attendance->student->fname}} {{$attendance->student->mname}} {{$attendance->student->sname}}">
              <label for="student">Student</label>
            </div>
            <div class="form-floating mb-4">
              <select class="form-select" id="lesson" name="lesson">
                @foreach ($lesson as $lesson)
                   <option value="{{$lesson->name}}" {{ $lesson->id == $attendance->lesson_id ? 'selected' : '' }}>{{$lesson->name}}</option>
                @endforeach
              </select>
              <label for="lesson">Lesson attended</label>
            </div>
            <x-form-actions :cancel-url="route('attendances.index')" />
          </form>
        </div>
          </div>
      </div>
    </div>
  <!-- END Hero -->

  <script type="text/javascript">
      var path = "{{ route('attendance-student-search') }}";
      var selectedStudentLabel = '';
      var $studentInput = $('#student');
      $studentInput.on('input.studentAutocomplete', function () {
          if (this.value.trim() !== selectedStudentLabel) {
              selectedStudentLabel = '';
          }
      });
      $studentInput.typeahead({
          minLength: 2,
          autoSelect: true,
          highlight: true,
          source:  function (query, process) {
          if (selectedStudentLabel && query.trim() === selectedStudentLabel) {
              return process([]);
          }
          return $.get(path, { search: query })
              .done(data => process(data.map(student => student.text)))
              .fail(() => {
                  Swal.fire('Error', 'Unable to search students. Please try again.', 'error');
                  process([]);
              });
          },
          updater: function (studentName) {
              selectedStudentLabel = studentName;
              return studentName;
          }
      });
  </script>

@endsection
