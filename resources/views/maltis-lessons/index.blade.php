@extends('layouts.backend')

@section('content')
<div id="maltis-lessons">
    <div class="bg-body-light">
        <div class="content content-full">
            <div class="d-flex flex-sm-row justify-content-sm-between align-items-sm-center">
                <div class="flex-grow-1">
                    <h1 class="fs-3 fw-semibold my-2 my-sm-3">MaLTIS lessons</h1>
                </div>
                <x-actions-dropdown>
                    @can('create maltis lesson records')
                    <button type="button" class="dropdown-item" @click="openAdd">
                        <i class="fa fa-fw fa-plus me-1" aria-hidden="true"></i> Add MaLTIS record
                    </button>
                    @endcan
                </x-actions-dropdown>
            </div>
        </div>
    </div>

    <div class="content content-full">
        <div class="block block-rounded block-bordered">
            <div class="block-content block-content-full">
                <div v-if="pageError" class="alert alert-danger" role="alert">@{{ pageError }}</div>
                <div class="table-responsive">
                    <table id="maltis-lessons-table" class="table table-bordered table-striped table-vcenter text-nowrap mb-0 fs-sm" style="width: max-content; min-width: 100%; table-layout: auto;">
                        <thead class="thead-dark">
                            <tr>
                                <th>Student</th>
                                <th>TRN</th>
                                <th>Lesson type</th>
                                <th>Entered on</th>
                                <th>Recorded by</th>
                                <th>Status</th>
                                <th class="text-center">Proof</th>
                                <th class="text-center">Actions</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>

        <teleport to="body">
        <div class="modal fade" id="maltis-record-modal" tabindex="-1" aria-labelledby="maltis-record-modal-title" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-lg">
                <div class="modal-content">
                    <div class="modal-header bg-primary">
                        <h5 class="modal-title text-white" id="maltis-record-modal-title">@{{ editing ? 'Edit MaLTIS lesson' : 'Add MaLTIS lesson' }}</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <form @submit.prevent="save" enctype="multipart/form-data">
                        <div class="modal-body">
                            <div v-if="formError" class="alert alert-danger" role="alert">@{{ formError }}</div>
                            <div class="row g-3">
                                <div class="col-md-12">
                                    <label class="form-label" for="maltis-student">Student</label>
                                    <input
                                        id="maltis-student"
                                        v-model="form.student_name"
                                        @input="studentSearch"
                                        @blur="clearUnselectedStudent"
                                        type="text"
                                        class="form-control"
                                        placeholder="Type a student name or TRN"
                                        autocomplete="off"
                                        required>
                                    <div v-if="formErrors.student_id" class="text-danger fs-sm">@{{ formErrors.student_id[0] }}</div>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="maltis-lesson-type">Type of lesson</label>
                                    <select id="maltis-lesson-type" v-model="form.lesson_type_option_id" class="form-select" required>
                                        <option value="">Select an expense option</option>
                                        <option v-for="option in lessonTypeOptions" :key="option.id" :value="option.id">
                                            @{{ option.expense_type.name }} - @{{ option.name }}
                                        </option>
                                    </select>
                                    <div v-if="formErrors.lesson_type_option_id" class="text-danger fs-sm">@{{ formErrors.lesson_type_option_id[0] }}</div>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="maltis-entered-at">Entered on</label>
                                    <input id="maltis-entered-at" v-model="form.entered_at" type="datetime-local" class="form-control" required>
                                    <div v-if="formErrors.entered_at" class="text-danger fs-sm">@{{ formErrors.entered_at[0] }}</div>
                                </div>
                                <div class="col-md-12">
                                    <label class="form-label" for="maltis-proof">Proof</label>
                                    <input id="maltis-proof" @change="handleProof" type="file" class="form-control" accept="image/jpeg,image/png,image/webp" :required="!editing">
                                    <div class="form-text">@{{ editing ? 'Leave blank to keep the current proof. JPG, PNG or WebP, maximum 5 MB.' : 'JPG, PNG or WebP. Maximum 5 MB.' }}</div>
                                    <div v-if="formErrors.proof" class="text-danger fs-sm">@{{ formErrors.proof[0] }}</div>
                                </div>
                                <div class="col-md-12">
                                    <label class="form-label" for="maltis-notes">Notes <span class="text-muted">(optional)</span></label>
                                    <textarea id="maltis-notes" v-model="form.notes" class="form-control" rows="3"></textarea>
                                </div>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-alt-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-primary" :disabled="saving">
                                <span v-if="saving" class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>
                                @{{ editing ? 'Update' : 'Save' }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="modal fade" id="maltis-details-modal" tabindex="-1" aria-labelledby="maltis-details-modal-title" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered modal-lg">
                    <div class="modal-content">
                        <div class="modal-header bg-primary">
                            <h5 class="modal-title text-white" id="maltis-details-modal-title">@{{ detailMode === 'review' && detailRecord && detailRecord.status === 'reviewed' ? 'Approve MaLTIS record' : detailMode === 'review' ? 'Review MaLTIS record' : 'MaLTIS record' }}</h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body" v-if="detailRecord">
                            <dl class="row mb-0">
                                <dt class="col-sm-4">Student</dt>
                                <dd class="col-sm-8">@{{ detailRecord.student_name || '-' }} <span v-if="detailRecord.student_trn" class="text-muted">(@{{ detailRecord.student_trn }})</span></dd>
                                <dt class="col-sm-4">Lesson type</dt>
                                <dd class="col-sm-8">@{{ detailRecord.lesson_type }}</dd>
                                <dt class="col-sm-4">Entered on</dt>
                                <dd class="col-sm-8">@{{ formatDate(detailRecord.entered_at) }}</dd>
                                <dt class="col-sm-4">Recorded by</dt>
                                <dd class="col-sm-8">@{{ detailRecord.creator_name || '-' }}</dd>
                                <dt class="col-sm-4">Status</dt>
                                <dd class="col-sm-8 text-capitalize">@{{ detailRecord.status }}</dd>
                                <template v-if="detailRecord.status === 'reviewed' || detailRecord.status === 'approved'">
                                    <dt class="col-sm-4">Reviewed by</dt>
                                    <dd class="col-sm-8">@{{ detailRecord.reviewer_name || '-' }}</dd>
                                    <dt class="col-sm-4">Reviewed on</dt>
                                    <dd class="col-sm-8">@{{ formatDate(detailRecord.reviewed_at) }}</dd>
                                </template>
                                <template v-if="detailRecord.status === 'approved'">
                                    <dt class="col-sm-4">Approved by</dt>
                                    <dd class="col-sm-8">@{{ detailRecord.approver_name || '-' }}</dd>
                                    <dt class="col-sm-4">Approved on</dt>
                                    <dd class="col-sm-8">@{{ formatDate(detailRecord.approved_at) }}</dd>
                                </template>
                                <template v-if="detailRecord.status === 'rejected'">
                                    <dt class="col-sm-4">Rejected by</dt>
                                    <dd class="col-sm-8">@{{ detailRecord.rejecter_name || '-' }}</dd>
                                    <dt class="col-sm-4">Rejected on</dt>
                                    <dd class="col-sm-8">@{{ formatDate(detailRecord.rejected_at) }}</dd>
                                    <dt class="col-sm-4">Rejection reason</dt>
                                    <dd class="col-sm-8 text-break">@{{ detailRecord.rejection_reason }}</dd>
                                </template>
                                <dt class="col-sm-4">Notes</dt>
                                <dd class="col-sm-8 text-break">@{{ detailRecord.notes || '-' }}</dd>
                                <dt class="col-sm-4">Proof</dt>
                                <dd class="col-sm-8">
                                    <button type="button" class="btn btn-link p-0" @click="openProof(detailRecord.proof_url)">View proof</button>
                                </dd>
                            </dl>
                            <div v-if="detailMode === 'review' && detailRecord.can_reject && rejecting" class="mt-3">
                                <label class="form-label" for="maltis-rejection-reason">Reason for rejection <span class="text-danger">*</span></label>
                                <textarea id="maltis-rejection-reason" v-model="rejectionReason" class="form-control" rows="3" maxlength="2000" required></textarea>
                                <div v-if="rejectionError" class="text-danger fs-sm mt-1">@{{ rejectionError }}</div>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button v-if="detailMode === 'review' && detailRecord && detailRecord.can_review && detailRecord.status === 'pending' && !rejecting" type="button" class="btn btn-primary" :disabled="saving" @click="markReviewed(detailRecord.id)">
                                <i class="fa fa-check me-1" aria-hidden="true"></i> Mark Reviewed
                            </button>
                            <button v-if="detailMode === 'review' && detailRecord && detailRecord.can_approve && detailRecord.status === 'reviewed' && !rejecting" type="button" class="btn btn-success" :disabled="saving" @click="approveRecord(detailRecord.id)">
                                <i class="fa fa-check me-1" aria-hidden="true"></i> Approve
                            </button>
                            <button v-if="detailMode === 'review' && detailRecord && detailRecord.can_reject && !rejecting" type="button" class="btn btn-danger" :disabled="saving" @click="beginReject">
                                <i class="fa fa-times me-1" aria-hidden="true"></i> Reject
                            </button>
                            <button v-if="detailMode === 'review' && detailRecord && detailRecord.can_reject && rejecting" type="button" class="btn btn-alt-secondary" :disabled="saving" @click="cancelReject">
                                Cancel
                            </button>
                            <button v-if="detailMode === 'review' && detailRecord && detailRecord.can_reject && rejecting" type="button" class="btn btn-danger" :disabled="saving || !rejectionReason.trim()" @click="rejectRecord(detailRecord.id)">
                                <span v-if="saving" class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>
                                Confirm rejection
                            </button>
                            <button type="button" class="btn btn-alt-secondary" data-bs-dismiss="modal">Close</button>
                    </div>
                </div>
            </div>
        </div>

        <div class="modal fade" id="maltis-proof-modal" tabindex="-1" aria-labelledby="maltis-proof-modal-title" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-xl">
                <div class="modal-content">
                    <div class="modal-header bg-primary">
                        <h5 class="modal-title text-white" id="maltis-proof-modal-title">Proof</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body text-center">
                        <div v-if="proofError" class="alert alert-danger mb-0" role="alert">Unable to load the proof.</div>
                        <img v-else-if="proofUrl" :src="proofUrl" @@error="proofError = true" class="img-fluid" style="max-height: 75vh" alt="MaLTIS proof">
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-alt-secondary" data-bs-dismiss="modal">Close</button>
                    </div>
                </div>
            </div>
        </div>
        </teleport>
    </div>
</div>

<script>
    createApp({
        setup() {
            const lessonTypeOptions = ref(@json($lessonTypeOptions));
            const form = ref({ id: null, student_id: '', student_name: '', lesson_type_option_id: '', entered_at: '', notes: '', proof: null });
            const editing = ref(false);
            const formErrors = ref({});
            const formError = ref('');
            const pageError = ref('');
            const saving = ref(false);
            const modal = () => bootstrap.Modal.getOrCreateInstance(document.getElementById('maltis-record-modal'));
            const detailsModal = () => bootstrap.Modal.getOrCreateInstance(document.getElementById('maltis-details-modal'));
            const proofModal = () => bootstrap.Modal.getOrCreateInstance(document.getElementById('maltis-proof-modal'));
            const detailRecord = ref(null);
            const detailMode = ref('view');
            const proofUrl = ref('');
            const proofError = ref(false);
            const rejecting = ref(false);
            const rejectionReason = ref('');
            const rejectionError = ref('');
            let table = null;
            let studentSearchVersion = 0;

            const formatDate = (value) => value
                ? new Date(value).toLocaleString('en-GB', { dateStyle: 'medium', timeStyle: 'short' })
                : '-';

            const openAdd = () => {
                const now = new Date();
                now.setMinutes(now.getMinutes() - now.getTimezoneOffset());
                selectedStudentLabel = '';
                editing.value = false;
                form.value = { id: null, student_id: '', student_name: '', lesson_type_option_id: '', entered_at: now.toISOString().slice(0, 16), notes: '', proof: null };
                formErrors.value = {};
                formError.value = '';
                document.getElementById('maltis-proof').value = '';
                document.getElementById('maltis-proof').required = true;
                modal().show();
            };

            let selectedStudentLabel = '';

            const studentSearch = () => {
                studentSearchVersion++;
                const currentInput = ($('#maltis-student').val() || '').trim();
                if (form.value.student_id && currentInput !== selectedStudentLabel) {
                    form.value.student_id = '';
                }
                if (selectedStudentLabel && currentInput !== selectedStudentLabel) {
                    selectedStudentLabel = '';
                }
                formError.value = '';
            };

            const initializeStudentTypeahead = () => {
                $('#maltis-student').typeahead({
                    minLength: 2,
                    autoSelect: true,
                    highlight: true,
                    source: (query, process) => {
                        const requestVersion = ++studentSearchVersion;
                        if (selectedStudentLabel && query.trim() === selectedStudentLabel) {
                            process([]);
                            return;
                        }

                        $.get(@json(route('maltis-lessons.student-search')), {
                            student: query
                        }).done((students) => {
                            if (requestVersion !== studentSearchVersion) return;
                            formError.value = '';
                            process(students);
                        }).fail((_request, status) => {
                            if (requestVersion !== studentSearchVersion || status === 'abort') return;
                            formError.value = 'Unable to search students. Please try again.';
                            process([]);
                        });
                    },
                    updater: (student) => {
                        selectedStudentLabel = student.name;
                        form.value.student_id = student.id;
                        form.value.student_name = student.name;
                        return student.name;
                    }
                });
            };

            const clearUnselectedStudent = () => {
                if (!form.value.student_id) {
                    form.value.student_name = '';
                }
            };

            const markReviewed = async (recordId) => {
                if (saving.value) return;

                saving.value = true;
                pageError.value = '';
                try {
                    const response = await axios.post(
                        @json(url('/maltis-lessons')) + '/' + encodeURIComponent(recordId) + '/review'
                    );
                    table.ajax.reload(null, false);
                    detailRecord.value = await loadRecord(recordId);
                    Swal.fire({
                        icon: 'success',
                        title: response.data.message,
                        toast: true,
                        timer: 2500,
                        position: 'top-end',
                        showConfirmButton: false
                    });
                } catch (error) {
                    pageError.value = error.response?.data?.message || 'Unable to mark the MaLTIS record as reviewed.';
                } finally {
                    saving.value = false;
                }
            };

            const handleProof = (event) => {
                form.value.proof = event.target.files[0] || null;
            };

            const save = async () => {
                if (saving.value) return;
                if (!editing.value && !form.value.proof) {
                    formError.value = 'A proof is required.';
                    return;
                }
                if (!form.value.student_id) {
                    formError.value = 'Select a student from the search results.';
                    return;
                }

                saving.value = true;
                formErrors.value = {};
                formError.value = '';
                try {
                    const payload = new FormData();
                    payload.append('student_id', form.value.student_id);
                    payload.append('lesson_type_option_id', form.value.lesson_type_option_id);
                    payload.append('entered_at', form.value.entered_at);
                    payload.append('notes', form.value.notes || '');
                    if (form.value.proof) payload.append('proof', form.value.proof);

                    let response;
                    if (editing.value) {
                        payload.append('_method', 'PUT');
                        response = await axios.post(
                            @json(url('/maltis-lessons')) + '/' + encodeURIComponent(form.value.id),
                            payload,
                            { headers: { 'Content-Type': 'multipart/form-data' } }
                        );
                    } else {
                        response = await axios.post(@json(route('maltis-lessons.store')), payload, {
                            headers: { 'Content-Type': 'multipart/form-data' }
                        });
                    }
                    table.ajax.reload(null, false);
                    modal().hide();
                    Swal.fire({
                        icon: 'success',
                        title: response.data.message,
                        toast: true,
                        timer: 2500,
                        position: 'top-end',
                        showConfirmButton: false
                    });
                } catch (error) {
                    formErrors.value = error.response?.data?.errors || {};
                    formError.value = error.response?.data?.message || 'Unable to save the MaLTIS record. Please try again.';
                } finally {
                    saving.value = false;
                }
            };

            const loadRecord = async (recordId) => {
                const response = await axios.get(
                    @json(url('/maltis-lessons')) + '/' + encodeURIComponent(recordId)
                );
                return response.data;
            };

            const openDetails = async (recordId, mode) => {
                pageError.value = '';
                detailRecord.value = null;
                detailMode.value = mode;
                rejecting.value = false;
                rejectionReason.value = '';
                rejectionError.value = '';
                try {
                    if (mode === 'review') {
                        const response = await axios.get(
                            @json(url('/maltis-lessons')) + '/' + encodeURIComponent(recordId) + '/review'
                        );
                        detailRecord.value = response.data;
                    } else {
                        detailRecord.value = await loadRecord(recordId);
                    }
                    detailsModal().show();
                } catch (error) {
                    pageError.value = error.response?.data?.message || 'Unable to load the MaLTIS record.';
                }
            };

            const openProof = (url) => {
                proofUrl.value = url;
                proofError.value = false;

                const detailsElement = document.getElementById('maltis-details-modal');
                const proofElement = document.getElementById('maltis-proof-modal');
                detailsElement.addEventListener('hidden.bs.modal', () => {
                    proofElement.addEventListener('hidden.bs.modal', () => detailsModal().show(), { once: true });
                    proofModal().show();
                }, { once: true });
                detailsModal().hide();
            };

            const openEdit = async (recordId) => {
                pageError.value = '';
                formErrors.value = {};
                formError.value = '';
                try {
                    const record = await loadRecord(recordId);
                    editing.value = true;
                    selectedStudentLabel = record.student_name;
                    form.value = {
                        id: record.id,
                        student_id: record.student_id,
                        student_name: record.student_name,
                        lesson_type_option_id: record.lesson_type_option_id,
                        entered_at: record.entered_at,
                        notes: record.notes || '',
                        proof: null
                    };
                    document.getElementById('maltis-proof').value = '';
                    document.getElementById('maltis-proof').required = false;
                    modal().show();
                } catch (error) {
                    pageError.value = error.response?.data?.message || 'Unable to load the MaLTIS record for editing.';
                }
            };

            const approveRecord = async (recordId) => {
                if (saving.value) return;

                saving.value = true;
                pageError.value = '';
                try {
                    const response = await axios.post(
                        @json(url('/maltis-lessons')) + '/' + encodeURIComponent(recordId) + '/approve'
                    );
                    table.ajax.reload(null, false);
                    if (detailRecord.value && detailRecord.value.id === recordId) {
                        detailRecord.value = await loadRecord(recordId);
                    }
                    Swal.fire({
                        icon: 'success',
                        title: response.data.message,
                        toast: true,
                        timer: 2500,
                        position: 'top-end',
                        showConfirmButton: false
                    });
                } catch (error) {
                    pageError.value = error.response?.data?.message || 'Unable to approve the MaLTIS record.';
                } finally {
                    saving.value = false;
                }
            };

            const beginReject = () => {
                rejecting.value = true;
                rejectionReason.value = '';
                rejectionError.value = '';
            };

            const cancelReject = () => {
                rejecting.value = false;
                rejectionReason.value = '';
                rejectionError.value = '';
            };

            const rejectRecord = async (recordId) => {
                if (saving.value) return;
                const reason = rejectionReason.value.trim();
                if (!reason) {
                    rejectionError.value = 'Enter a reason for rejecting this record.';
                    return;
                }

                saving.value = true;
                rejectionError.value = '';
                try {
                    const response = await axios.post(
                        @json(url('/maltis-lessons')) + '/' + encodeURIComponent(recordId) + '/reject',
                        { rejection_reason: reason }
                    );
                    table.ajax.reload(null, false);
                    detailRecord.value = await loadRecord(recordId);
                    rejecting.value = false;
                    rejectionReason.value = '';
                    Swal.fire({
                        icon: 'success',
                        title: response.data.message,
                        toast: true,
                        timer: 2500,
                        position: 'top-end',
                        showConfirmButton: false
                    });
                } catch (error) {
                    rejectionError.value = error.response?.data?.errors?.rejection_reason?.[0]
                        || error.response?.data?.message
                        || 'Unable to reject the MaLTIS record.';
                } finally {
                    saving.value = false;
                }
            };

            const confirmDelete = async (recordId) => {
                const result = await Swal.fire({
                    title: 'Delete MaLTIS record?',
                    text: 'This action cannot be undone.',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#d33',
                    confirmButtonText: 'Delete'
                });
                if (!result.isConfirmed) return;

                pageError.value = '';
                try {
                    const response = await axios.delete(
                        @json(url('/maltis-lessons')) + '/' + encodeURIComponent(recordId)
                    );
                    table.ajax.reload(null, false);
                    Swal.fire({
                        icon: 'success',
                        title: response.data.message,
                        toast: true,
                        timer: 2500,
                        position: 'top-end',
                        showConfirmButton: false
                    });
                } catch (error) {
                    pageError.value = error.response?.data?.message || 'Unable to delete the MaLTIS record. Please try again.';
                }
            };

            onMounted(() => {
                initializeStudentTypeahead();
                axios.defaults.headers.common['X-CSRF-TOKEN'] = document
                    .querySelector('meta[name="csrf-token"]')
                    .getAttribute('content');

                table = $('#maltis-lessons-table').DataTable({
                    processing: true,
                    serverSide: true,
                    autoWidth: true,
                    scrollCollapse: true,
                    scrollX: true,
                    order: [[3, 'desc']],
                    ajax: @json(route('maltis-lessons.data')),
                    columns: [
                        { data: 'student_name', name: 'student_name', render: $.fn.dataTable.render.text() },
                        { data: 'student_trn', name: 'students.trn', defaultContent: '-', render: $.fn.dataTable.render.text() },
                        { data: 'lesson_type', name: 'lesson_type', render: $.fn.dataTable.render.text() },
                        {
                            data: 'entered_at',
                            name: 'entered_at',
                            className: 'text-nowrap',
                            render: (value, type) => type === 'display' ? formatDate(value) : value
                        },
                        { data: 'creator_name', name: 'users.name', defaultContent: '-', render: $.fn.dataTable.render.text() },
                        {
                            data: 'status',
                            name: 'status',
                            className: 'text-center',
                            render: (value) => {
                                const labels = { pending: 'Pending', reviewed: 'Reviewed', approved: 'Approved', rejected: 'Rejected' };
                                const classes = { pending: 'bg-warning text-dark', reviewed: 'bg-info text-dark', approved: 'bg-success', rejected: 'bg-danger' };
                                return `<span class="badge ${classes[value] || 'bg-secondary'}">${labels[value] || 'Unknown'}</span>`;
                            }
                        },
                        {
                            data: null,
                            orderable: false,
                            searchable: false,
                            className: 'text-center',
                            render: (_value, _type, row) => {
                                const proofUrl = @json(url('/maltis-lessons')) + '/' + encodeURIComponent(row.id) + '/proof';
                                return `<a class="btn btn-sm btn-alt-primary" href="${proofUrl}" target="_blank" rel="noopener"><i class="fa fa-image me-1" aria-hidden="true"></i> View proof</a>`;
                            }
                        },
                        {
                            data: null,
                            orderable: false,
                            searchable: false,
                            className: 'text-center',
                            render: (_value, _type, row) => {
                                const id = encodeURIComponent(row.id);
                                const pending = row.status === 'pending';
                                const editButton = row.can_edit
                                    ? `<button type="button" class="dropdown-item js-edit-maltis-record" data-record-id="${id}" ${pending ? '' : 'disabled'}>Edit</button>`
                                    : '';
                                const deleteButton = row.can_delete
                                    ? `<button type="button" class="dropdown-item text-danger js-delete-maltis-record" data-record-id="${id}" ${pending ? '' : 'disabled'}>Delete</button>`
                                    : '';
                                const workflowAction = row.status === 'pending' && row.can_review
                                    ? 'Review'
                                    : row.status === 'reviewed' && row.can_approve
                                        ? 'Approve'
                                        : '';
                                const workflowButton = workflowAction
                                    ? `<button type="button" class="dropdown-item js-review-maltis-record" data-record-id="${id}">${workflowAction}</button>`
                                    : '';
                                return `<div class="dropdown">
                                    <button type="button" class="btn btn-sm btn-primary rounded-pill px-3 text-nowrap" data-bs-toggle="dropdown" aria-expanded="false">
                                        <i class="fa fa-angle-down me-1" aria-hidden="true"></i> Actions
                                    </button>
                                    <div class="dropdown-menu dropdown-menu-end">
                                        <button type="button" class="dropdown-item js-view-maltis-record" data-record-id="${id}">View</button>
                                        ${editButton}
                                        ${deleteButton}
                                        ${workflowButton}
                                    </div>
                                </div>`;
                            }
                        }
                    ],
                    language: {
                        emptyTable: 'No MaLTIS lesson records yet.',
                        processing: 'Loading MaLTIS lesson records...'
                    }
                });

                $('#maltis-lessons-table').on('click', '.js-delete-maltis-record', function () {
                    confirmDelete(decodeURIComponent($(this).attr('data-record-id')));
                });
                $('#maltis-lessons-table').on('click', '.js-view-maltis-record', function () {
                    openDetails(decodeURIComponent($(this).attr('data-record-id')), 'view');
                });
                $('#maltis-lessons-table').on('click', '.js-review-maltis-record', function () {
                    openDetails(decodeURIComponent($(this).attr('data-record-id')), 'review');
                });
                $('#maltis-lessons-table').on('click', '.js-edit-maltis-record', function () {
                    openEdit(decodeURIComponent($(this).attr('data-record-id')));
                });
            });

            onUnmounted(() => {
                studentSearchVersion++;
                $('#maltis-lessons-table').off('click', '.js-delete-maltis-record, .js-view-maltis-record, .js-review-maltis-record, .js-edit-maltis-record');
                if ($.fn.DataTable.isDataTable('#maltis-lessons-table')) {
                    $('#maltis-lessons-table').DataTable().destroy();
                }
            });

            return {
                lessonTypeOptions, form, formErrors, formError, pageError, saving,
                editing, detailRecord, detailMode, formatDate,
                proofUrl, proofError,
                rejecting, rejectionReason, rejectionError,
                openAdd, studentSearch, clearUnselectedStudent,
                handleProof, save, confirmDelete, openDetails, openEdit, approveRecord,
                markReviewed, beginReject, cancelReject, rejectRecord, openProof
            };
        }
    }).mount('#maltis-lessons');
</script>
@endsection
