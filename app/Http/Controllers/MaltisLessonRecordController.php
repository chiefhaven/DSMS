<?php

namespace App\Http\Controllers;

use App\Models\MaltisLessonRecord;
use App\Models\ExpenseType;
use App\Models\ExpenseTypeOption;
use App\Models\Student;
use App\Notifications\MaltisLessonApproved;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;
use Yajra\DataTables\Facades\DataTables;

class MaltisLessonRecordController extends Controller
{
    public function index(): View
    {
        $lessonTypeOptions = ExpenseTypeOption::query()
            ->whereHas('expenseType', fn ($query) => $query->where('is_active', true))
            ->with('expenseType:id,name')
            ->orderBy('name')
            ->get(['id', 'name', 'expense_type_id']);

        return view('maltis-lessons.index', compact('lessonTypeOptions'));
    }

    public function data(): JsonResponse
    {
        $records = DB::table('maltis_lesson_records')
            ->leftJoin('students', 'students.id', '=', 'maltis_lesson_records.student_id')
            ->leftJoin('users', 'users.id', '=', 'maltis_lesson_records.created_by')
            ->leftJoin('users as approvers', 'approvers.id', '=', 'maltis_lesson_records.approved_by')
            ->whereNull('maltis_lesson_records.deleted_at')
            ->select([
                'maltis_lesson_records.id',
                'maltis_lesson_records.lesson_type',
                'maltis_lesson_records.entered_at',
                'maltis_lesson_records.created_at',
                'maltis_lesson_records.created_by',
                'maltis_lesson_records.status',
                'maltis_lesson_records.approved_at',
                'students.trn as student_trn',
                'users.name as creator_name',
                'approvers.name as approver_name',
            ])
            ->selectRaw("TRIM(CONCAT_WS(' ', students.fname, students.mname, students.sname)) as student_name");

        return DataTables::of($records)
            ->addColumn('can_edit', fn () => auth()->user()->can('edit maltis lesson records'))
            ->addColumn('can_delete', fn () => auth()->user()->can('delete maltis lesson records'))
            ->addColumn('can_review', fn ($record) => $this->canReview($record->status))
            ->addColumn('can_approve', fn ($record) => $this->canApprove($record->status, $record->created_by))
            ->filterColumn('student_name', function ($query, $keyword): void {
                $query->whereRaw(
                    "CONCAT_WS(' ', students.fname, students.mname, students.sname) LIKE ?",
                    ["%{$keyword}%"]
                );
            })
            ->filterColumn('student_trn', function ($query, $keyword): void {
                $query->where('students.trn', 'LIKE', "%{$keyword}%");
            })
            ->filterColumn('creator_name', function ($query, $keyword): void {
                $query->where('users.name', 'LIKE', "%{$keyword}%");
            })
            ->orderColumn('student_name', "CONCAT_WS(' ', students.fname, students.mname, students.sname) $1")
            ->orderColumn('student_trn', 'students.trn $1')
            ->orderColumn('creator_name', 'users.name $1')
            ->orderColumn('entered_at', 'maltis_lesson_records.entered_at $1')
            ->toJson();
    }

    public function studentSearch(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'student' => ['nullable', 'string', 'max:100'],
        ]);
        $search = trim($validated['student'] ?? '');
        if (mb_strlen($search) < 2) {
            return response()->json([]);
        }
        $searchTerms = preg_split('/\s+/', $search, -1, PREG_SPLIT_NO_EMPTY);

        $students = Student::query()
            ->whereNotNull('course_id')
            ->where('course_id', '!=', '')
            ->where(function (Builder $query) use ($searchTerms): void {
                foreach ($searchTerms as $term) {
                    $query->where(function (Builder $termQuery) use ($term): void {
                        $pattern = "%{$term}%";
                        $termQuery->where('fname', 'LIKE', $pattern)
                            ->orWhere('mname', 'LIKE', $pattern)
                            ->orWhere('sname', 'LIKE', $pattern)
                            ->orWhere('trn', 'LIKE', $pattern);
                    });
                }
            })
            ->orderBy('fname')
            ->orderBy('mname')
            ->orderBy('sname')
            ->orderBy('id')
            ->limit(20)
            ->get(['id', 'fname', 'mname', 'sname', 'trn'])
            ->map(function (Student $student): array {
                $name = implode(' ', array_filter(
                    [$student->fname, $student->mname, $student->sname],
                    fn ($part) => $part !== null && trim($part) !== ''
                ));

                return [
                    'id' => $student->id,
                    'name' => $name,
                    'trn' => $student->trn,
                ];
            });

        return response()->json($students);
    }

    public function show(MaltisLessonRecord $record): JsonResponse
    {
        $record->load(['student', 'creator', 'reviewer', 'approver', 'rejecter']);
        $student = $record->student;
        $studentName = implode(' ', array_filter(
            [$student?->fname, $student?->mname, $student?->sname],
            fn ($part) => $part !== null && trim($part) !== ''
        ));

        return response()->json([
            'id' => $record->id,
            'student_id' => $record->student_id,
            'student_name' => $studentName,
            'student_trn' => $student?->trn,
            'lesson_type' => $record->lesson_type,
            'lesson_type_option_id' => $record->lesson_type_option_id,
            'entered_at' => $record->entered_at->format('Y-m-d\TH:i'),
            'notes' => $record->notes,
            'proof_url' => route('maltis-lessons.proof', $record),
            'creator_name' => $record->creator?->name,
            'created_by' => $record->created_by,
            'status' => $record->status,
            'reviewed_by' => $record->reviewed_by,
            'reviewed_at' => $record->reviewed_at?->toDateTimeString(),
            'reviewer_name' => $record->reviewer?->name,
            'approved_by' => $record->approved_by,
            'approved_at' => $record->approved_at?->toDateTimeString(),
            'approver_name' => $record->approver?->name,
            'rejected_by' => $record->rejected_by,
            'rejected_at' => $record->rejected_at?->toDateTimeString(),
            'rejection_reason' => $record->rejection_reason,
            'rejecter_name' => $record->rejecter?->name,
            'can_review' => $this->canReview($record->status),
            'can_approve' => $this->canApprove($record->status, $record->created_by),
            'can_reject' => $this->canReject($record->status, $record->created_by),
        ]);
    }

    public function review(MaltisLessonRecord $record): JsonResponse
    {
        return $this->show($record);
    }

    public function markReviewed(MaltisLessonRecord $record): JsonResponse
    {
        $reviewedRecord = DB::transaction(function () use ($record) {
            $lockedRecord = MaltisLessonRecord::query()
                ->lockForUpdate()
                ->findOrFail($record->id);
            abort_unless($lockedRecord->status === 'pending', 409, 'Only pending MaLTIS records can be reviewed.');

            $lockedRecord->status = 'reviewed';
            $lockedRecord->reviewed_by = auth()->id();
            $lockedRecord->reviewed_at = now();
            $lockedRecord->save();

            return $lockedRecord;
        });

        return response()->json([
            'message' => 'MaLTIS lesson record marked as reviewed.',
            'status' => $reviewedRecord->status,
            'reviewed_at' => $reviewedRecord->reviewed_at?->toDateTimeString(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'student_id' => ['required', 'uuid', 'exists:students,id'],
            'lesson_type_option_id' => [
                'required',
                'uuid',
                Rule::exists('expense_type_options', 'id')->where(
                    fn ($query) => $query->whereIn(
                        'expense_type_id',
                        ExpenseType::query()->where('is_active', true)->select('id')
                    )
                ),
            ],
            'entered_at' => ['required', 'date'],
            'notes' => ['nullable', 'string'],
            'proof' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);
        $lessonTypeOption = ExpenseTypeOption::findOrFail($validated['lesson_type_option_id']);

        $proofPath = $request->file('proof')->store('maltis-lessons', 'local');
        if (! $proofPath) {
            throw new \RuntimeException('Unable to store the MaLTIS screenshot.');
        }

        try {
            $record = DB::transaction(function () use ($validated, $proofPath, $lessonTypeOption) {
                return MaltisLessonRecord::create([
                    'student_id' => $validated['student_id'],
                    'lesson_type' => $lessonTypeOption->name,
                    'lesson_type_option_id' => $lessonTypeOption->id,
                    'entered_at' => $validated['entered_at'],
                    'notes' => $validated['notes'] ?? null,
                    'proof_path' => $proofPath,
                    'created_by' => auth()->id(),
                ]);
            });

            $record->load(['student', 'creator', 'lessonTypeOption.expenseType']);

            return response()->json([
                'message' => 'MaLTIS lesson record created.',
                'record' => $record,
            ], 201);
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($proofPath);
            throw $exception;
        }
    }

    public function update(Request $request, MaltisLessonRecord $record): JsonResponse
    {
        $validated = $request->validate([
            'student_id' => ['required', 'uuid', 'exists:students,id'],
            'lesson_type_option_id' => [
                'required',
                'uuid',
                Rule::exists('expense_type_options', 'id')->where(
                    fn ($query) => $query->whereIn(
                        'expense_type_id',
                        ExpenseType::query()->where('is_active', true)->select('id')
                    )
                ),
            ],
            'entered_at' => ['required', 'date'],
            'notes' => ['nullable', 'string'],
            'proof' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);
        $lessonTypeOption = ExpenseTypeOption::findOrFail($validated['lesson_type_option_id']);
        $newProofPath = $request->file('proof')?->store('maltis-lessons', 'local');
        if ($request->hasFile('proof') && ! $newProofPath) {
            throw new \RuntimeException('Unable to store the MaLTIS screenshot.');
        }

        try {
            $oldProofPath = DB::transaction(function () use ($validated, $lessonTypeOption, $newProofPath, $record) {
                $lockedRecord = MaltisLessonRecord::query()
                    ->lockForUpdate()
                    ->findOrFail($record->id);
                abort_unless($lockedRecord->status === 'pending', 409, 'Reviewed MaLTIS records cannot be edited.');

                $oldProofPath = $lockedRecord->proof_path;
                $lockedRecord->student_id = $validated['student_id'];
                $lockedRecord->lesson_type = $lessonTypeOption->name;
                $lockedRecord->lesson_type_option_id = $lessonTypeOption->id;
                $lockedRecord->entered_at = $validated['entered_at'];
                $lockedRecord->notes = $validated['notes'] ?? null;
                if ($newProofPath) {
                    $lockedRecord->proof_path = $newProofPath;
                }
                $lockedRecord->save();

                return $oldProofPath;
            });
        } catch (\Throwable $exception) {
            if ($newProofPath) {
                Storage::disk('local')->delete($newProofPath);
            }
            throw $exception;
        }

        if ($newProofPath && ! Storage::disk('local')->delete($oldProofPath)) {
            report(new \RuntimeException('Unable to replace MaLTIS screenshot: '.$oldProofPath));
        }

        return response()->json(['message' => 'MaLTIS lesson record updated.']);
    }

    public function approve(MaltisLessonRecord $record): JsonResponse
    {
        $approvedRecord = DB::transaction(function () use ($record) {
            $lockedRecord = MaltisLessonRecord::query()
                ->lockForUpdate()
                ->findOrFail($record->id);
            abort_unless($lockedRecord->status === 'reviewed', 409, 'Only reviewed MaLTIS records can be approved.');
            abort_if(
                (string) $lockedRecord->created_by === (string) auth()->id()
                    && ! $this->isSuperAdmin(),
                403,
                'You cannot approve a MaLTIS record you created.'
            );

            $lockedRecord->status = 'approved';
            $lockedRecord->approved_by = auth()->id();
            $lockedRecord->approved_at = now();
            $lockedRecord->save();

            return $lockedRecord;
        });

        $approvedRecord->loadMissing('student.User');
        $studentUser = $approvedRecord->student?->User;
        if (! $studentUser) {
            Log::warning('Approved MaLTIS record has no linked student account; notifications were skipped.', [
                'record_id' => $approvedRecord->id,
                'student_id' => $approvedRecord->student_id,
            ]);

            $message = 'MaLTIS lesson record approved, but no linked student account was available for notifications.';
        } else {
            try {
                $studentUser->notify(new MaltisLessonApproved($approvedRecord));
                $message = 'MaLTIS lesson record approved and student notifications dispatched.';
            } catch (Throwable $exception) {
                Log::error('Student notifications failed for approved MaLTIS record.', [
                    'record_id' => $approvedRecord->id,
                    'student_id' => $approvedRecord->student_id,
                    'student_user_id' => $studentUser->id,
                    'exception' => get_class($exception),
                ]);

                $message = 'MaLTIS lesson record approved, but one or more student notifications could not be dispatched.';
            }
        }

        return response()->json([
            'message' => $message,
            'status' => $approvedRecord->status,
            'approved_at' => $approvedRecord->approved_at?->toDateTimeString(),
        ]);
    }

    public function reject(Request $request, MaltisLessonRecord $record): JsonResponse
    {
        $validated = $request->validate([
            'rejection_reason' => ['required', 'string', 'max:2000'],
        ]);
        $reason = trim($validated['rejection_reason']);
        if ($reason === '') {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'rejection_reason' => 'A rejection reason is required.',
            ]);
        }

        $rejectedRecord = DB::transaction(function () use ($reason, $record) {
            $lockedRecord = MaltisLessonRecord::query()
                ->lockForUpdate()
                ->findOrFail($record->id);
            abort_unless(
                in_array($lockedRecord->status, ['pending', 'reviewed'], true),
                409,
                'Only pending or reviewed MaLTIS records can be rejected.'
            );
            abort_unless(
                ($lockedRecord->status === 'pending' && auth()->user()->can('review maltis lesson records'))
                    || ($lockedRecord->status === 'reviewed' && auth()->user()->can('approve maltis lesson records')),
                403,
                'You do not have permission to reject this MaLTIS record at its current stage.'
            );
            abort_if(
                (string) $lockedRecord->created_by === (string) auth()->id(),
                403,
                'You cannot reject a MaLTIS record you created.'
            );

            $lockedRecord->status = 'rejected';
            $lockedRecord->rejected_by = auth()->id();
            $lockedRecord->rejected_at = now();
            $lockedRecord->rejection_reason = $reason;
            $lockedRecord->save();

            return $lockedRecord;
        });

        return response()->json([
            'message' => 'MaLTIS lesson record rejected.',
            'status' => $rejectedRecord->status,
            'rejected_at' => $rejectedRecord->rejected_at?->toDateTimeString(),
        ]);
    }

    private function canApprove(?string $status, ?string $createdBy): bool
    {
        $user = auth()->user();

        return $status === 'reviewed'
            && $user->can('approve maltis lesson records')
            && ((string) $createdBy !== (string) $user->id || $this->isSuperAdmin());
    }

    private function canReview(?string $status): bool
    {
        return $status === 'pending'
            && auth()->user()->can('review maltis lesson records');
    }

    private function canReject(?string $status, ?string $createdBy): bool
    {
        $user = auth()->user();
        $allowedAtStage = ($status === 'pending' && $user->can('review maltis lesson records'))
            || ($status === 'reviewed' && $user->can('approve maltis lesson records'));

        return $allowedAtStage
            && (string) $createdBy !== (string) $user->id;
    }

    private function isSuperAdmin(): bool
    {
        return auth()->user()->hasAnyRole(['superAdmin', 'Super-Admin']);
    }

    public function proof(MaltisLessonRecord $record)
    {
        abort_unless(Storage::disk('local')->exists($record->proof_path), 404);

        return Storage::disk('local')->response($record->proof_path);
    }

    public function destroy(MaltisLessonRecord $record): JsonResponse
    {
        $proofPath = DB::transaction(function () use ($record) {
            $lockedRecord = MaltisLessonRecord::query()
                ->lockForUpdate()
                ->findOrFail($record->id);
            abort_unless($lockedRecord->status === 'pending', 409, 'Reviewed MaLTIS records cannot be deleted.');

            $proofPath = $lockedRecord->proof_path;
            $lockedRecord->delete();

            return $proofPath;
        });

        if (! Storage::disk('local')->delete($proofPath)) {
            report(new \RuntimeException('Unable to delete MaLTIS screenshot: '.$proofPath));
        }

        return response()->json(['message' => 'MaLTIS lesson record deleted.']);
    }
}
