<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\Instructor;
use App\Models\Student;
use Illuminate\Http\Request;
use RealRashid\SweetAlert\Facades\Alert;
use App\Enums\ServerStatus;
use Illuminate\Validation\Rule;
use Illuminate\Support\Str;
use Mpdf\Tag\A;
use Yajra\DataTables\Facades\DataTables;

class CourseController extends Controller
{
    public function __construct()
    {

        $this->middleware('permission:view courses')->only(['index', 'show', 'showPage']);
        $this->middleware('permission:create courses')->only(['create', 'store']);
        $this->middleware('permission:edit courses')->only(['edit', 'update']);
        $this->middleware('permission:delete courses')->only('destroy');
        $this->middleware('permission:edit course lessons')->only('updateCourseLessons');

    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        if ($request->ajax()) {
            $courses = Course::query()
                ->select('courses.*')
                ->withCount([
                    'student as active_students_count' => fn ($query) => $query->where('status', '!=', 'Finished'),
                    'student as total_students_count',
                ])
                ->withSum([
                    'lessons as theory_count' => fn ($query) => $query->whereHas(
                        'department',
                        fn ($department) => $department->whereRaw('LOWER(name) = ?', ['theory'])
                    ),
                    'lessons as practical_count' => fn ($query) => $query->whereHas(
                        'department',
                        fn ($department) => $department->whereRaw('LOWER(name) = ?', ['practical'])
                    ),
                ], 'course_lesson.lesson_quantity');

            return DataTables::eloquent($courses)
                ->editColumn('price', fn (Course $course) => 'K' . number_format((float) $course->price, 2))
                ->editColumn('theory_count', fn (Course $course) => (int) ($course->theory_count ?? 0))
                ->editColumn('practical_count', fn (Course $course) => (int) ($course->practical_count ?? 0))
                ->addColumn('actions', fn (Course $course) => view('courses.partials.actions', compact('course'))->render())
                ->rawColumns(['actions'])
                ->only([
                    'id', 'name', 'class', 'short_description', 'price', 'theory_count',
                    'practical_count', 'active_students_count', 'total_students_count', 'actions',
                ])
                ->toJson();
        }

        return view('courses.courses');
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {

        $instructor = Instructor::get();
        return view('courses.addcourse', compact('instructor'));
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        $messages = [
            'course_name.required' => 'Course name is required!',
            'course_description.required'   => 'Course description is required',
            'course_price.required' => 'Price is required!',
            //'course_practicals.required' => 'Practicals number of days is required',
            //'course_practicals.numeric' => 'Practicals number of days must be a number',
            //'course_theory.numeric' => 'Theory number of days must be a number',
            //'course_theory.required'   => 'Theory number of days is required',
            'course_code.required'   => 'Course Code is required',
        ];

        // Validate the request
        $this->validate($request, [
            'course_name'  =>'required',
            'course_description' =>'required',
            'course_price'   =>'required | numeric|min:0',
            //'course_practicals' =>'required | numeric|min:0',
            //'course_theory' =>'required | numeric|min:0',
            'course_code' => ['required', Rule::in(['B', 'C1'])],

        ], $messages);

        $post = $request->All();

        $course = new Course;

        $course->name = $post['course_name'];
        $course->class = $post['course_code'];
        $course->short_description = $post['course_description'];
        $course->price = $post['course_price'];
        $course->duration = 0;
        //$course->practicals = $post['course_practicals'];
        //$course->theory = $post['course_theory'];

        $course->save();
        if ($request->expectsJson()) {
            return response()->json(['message' => 'Course created successfully.'], 201);
        }

        return redirect()->route('courses.index')->with('message', 'New course added!');
    }

    /**
     * Display the specified resource.
     *
     * @param  \App\Models\Course  $course
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        // Fetch the course along with the related instructor
        $course = Course::with('Instructor', 'lessons')->find($id);

        if (!$course) {
            return response()->json(['error' => 'Course not found'], 404);
        }

        // Get the count of theory lessons
        $theoryCount = $course->lessons()
        ->whereHas('department', function($query) {
            $query->where('name', 'Theory');
        })
        ->sum('course_lesson.lesson_quantity'); // Specify the pivot table

        // Get the count of practical lessons
        $practicalCount = $course->lessons()
        ->whereHas('department', function($query) {
            $query->where('name', 'Practical');
        })
        ->sum('course_lesson.lesson_quantity'); // Specify the pivot table

        // Return a JSON response with actual values
        return response()->json([
            'course' => $course, // course data
            'theoryCount' => $theoryCount, // theory lesson count
            'practicalCount' => $practicalCount, // practical lesson count
        ]);
    }


    /**
     * Show the form for editing the specified resource.
     *
     * @param  \App\Models\Course  $course
     * @return \Illuminate\Http\Response
     */
    public function showPage($id)
    {
        $course = Course::findOrFail($id);
        $courseId = $course->getKey();

        return view('courses.viewcourse', compact('courseId'));
    }

    public function edit(Request $request, ?Course $course = null)
    {
        $course = $this->resolveCourse($request, $course)->load('Instructor');
        return view('courses.editcourse', compact('course'));
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \App\Models\Course  $course
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, ?Course $course = null)
    {
        $course = $this->resolveCourse($request, $course);
        $messages = [
            'course_name.required' => 'Course name is required!',
            'course_description.required'   => 'Course description is required',
            'course_price.required' => 'Price is required!',
            //'course_practicals.required' => 'Practicals number of days is required',
            //'course_practicals.numeric' => 'Practicals number of days must be a number',
            //'course_theory.numeric' => 'Theory number of days must be a number',
            //'course_theory.required'   => 'Theory number of days is required',
        ];

        // Validate the request
        $this->validate($request, [
            'course_name'  =>'required',
            'course_description' =>'required',
            'course_price'   =>'required | numeric|min:0',
            'course_code' => ['required', Rule::in(['B', 'C1'])],
            //'course_practicals' =>'required | numeric|min:0',
            //'course_theory' =>'required | numeric|min:0'

        ], $messages);

        $post = $request->All();

        $course->name = $post['course_name'];
        $course->class = $post['course_code'];
        $course->short_description = $post['course_description'];
        $course->price = $post['course_price'];
        //$course->duration = $post['course_practicals'] + $post['course_theory'];
        //$course->practicals = $post['course_practicals'];
        //$course->theory = $post['course_theory'];

        $course->save();

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Course updated successfully.']);
        }

        return redirect()->route('courses.index')->with('message', 'Course updated successifully!');
    }

    public function updateCourseLessons(Request $request, Course $course)
    {
        $messages = [
            'courseId.required' => 'Course is required!',
        ];

        // Validate the request
        $this->validate($request, [
            'courseId'  =>'required',

        ], $messages);

        $post = $request->all();

        // Retrieve the lessons and their quantities
        $lessons = $post['courseLessons'];

        // Find the course
        $course = Course::find($post['courseId']); // Find the course by its ID

        // Ensure course exists to avoid null errors
        if (!$course) {
            return response()->json(['error' => 'Course not found.'], 404);
        }

        // Prepare the lessons with pivot data
        $lessonData = [];

        foreach ($lessons as $lesson) {
            $lessonData[$lesson['id']] = [
                'id' => Str::uuid(), // Generate a unique UUID for the pivot table
                'lesson_quantity' => $lesson['lesson_quantity'], // Use lesson_quantity from the request
                'order' => $lesson['order'], // Use lesson_quantity from the request
            ];
        }

        // Attach or sync the lessons with pivot data
        $course->lessons()->sync($lessonData);

        $course->save();

        return response()->json(['message' => 'Course lessons updated successifully!']);
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  \App\Models\Course  $course
     * @return \Illuminate\Http\Response
     */
    public function destroy(Request $request, ?Course $course = null)
    {
        $course = $this->resolveCourse($request, $course);
        $id = $course->getKey();
        $studentlist = Student::where('course_id', $id)->where('status', '!=', 'Finished')->get();
        $studentCount = $studentlist->count();

        if($studentCount > 0){

            Alert::toast('There are active students enrolled to this course, delete them first', 'error');
        }
        else{

            $course->delete();
            Alert::toast('Course deleted successifully', 'success');
        }

        return redirect()->route('courses.index');
    }

    private function resolveCourse(Request $request, ?Course $course): Course
    {
        if ($course && $course->exists) {
            return $course;
        }

        return Course::findOrFail($request->route('course') ?? $request->route('id') ?? $request->input('course_id'));
    }
}
