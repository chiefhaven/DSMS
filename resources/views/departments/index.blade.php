@extends('layouts.backend')

@section('content')
<div id="academic-departments">
    <div class="bg-body-light">
        <div class="content content-full">
            <div class="d-flex flex-sm-row justify-content-sm-between align-items-sm-center">
                <div class="flex-grow-1">
                    <h1 class="fs-3 fw-semibold my-2 my-sm-3">Academic departments</h1>
                    <p class="text-muted mb-0">Manage departments used to organize lessons and instructors.</p>
                </div>
                <x-actions-dropdown>
                    <button type="button" class="dropdown-item" @click="openAdd">
                        <i class="fa fa-fw fa-plus me-1" aria-hidden="true"></i> Add department
                    </button>
                </x-actions-dropdown>
            </div>
        </div>
    </div>

    <div class="content content-full">
        <div class="block block-rounded block-bordered">
            <div class="block-header block-header-default">
                <h2 class="block-title">School departments</h2>
            </div>
            <div class="block-content block-content-full">
                <div v-if="pageError" class="alert alert-danger" role="alert">@{{ pageError }}</div>
                <div class="table-responsive">
                    <table class="table table-bordered table-striped table-vcenter mb-0 fs-sm">
                        <thead class="thead-dark">
                            <tr>
                                <th>Name</th>
                                <th>Code</th>
                                <th>Description</th>
                                <th class="text-center">Instructors</th>
                                <th class="text-center">Lessons</th>
                                <th class="text-center">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-if="departments.length === 0">
                                <td colspan="6" class="text-center text-muted py-4">No academic departments yet.</td>
                            </tr>
                            <tr v-for="department in departments" :key="department.id">
                                <td class="fw-semibold">@{{ department.name }}</td>
                                <td>@{{ department.code || '-' }}</td>
                                <td class="text-wrap">@{{ department.description || '-' }}</td>
                                <td class="text-center">@{{ department.instructors_count }}</td>
                                <td class="text-center">@{{ department.lessons_count }}</td>
                                <td class="text-center text-nowrap">
                                    <div class="dropdown d-inline-block">
                                        <button type="button" class="btn btn-sm btn-primary rounded-pill px-3 text-nowrap" data-bs-toggle="dropdown" aria-expanded="false">
                                            <i class="fa fa-angle-down me-1" aria-hidden="true"></i> Actions
                                        </button>
                                        <div class="dropdown-menu dropdown-menu-end">
                                            <button type="button" class="dropdown-item" @click="openEdit(department)">
                                                <i class="fa fa-pencil me-3" aria-hidden="true"></i> Edit
                                            </button>
                                            <button v-if="!department.is_protected" type="button" class="dropdown-item text-danger" @click="confirmDelete(department)">
                                                <i class="fa fa-trash me-3" aria-hidden="true"></i> Delete
                                            </button>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="modal fade" id="academic-department-modal" tabindex="-1" aria-labelledby="academic-department-modal-title" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header bg-primary">
                        <h5 class="modal-title text-white" id="academic-department-modal-title">
                            @{{ form.id ? 'Edit academic department' : 'Add academic department' }}
                        </h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <form @submit.prevent="save">
                        <div class="modal-body">
                            <div v-if="formError" class="alert alert-danger" role="alert">@{{ formError }}</div>
                            <div class="mb-3">
                                <label class="form-label" for="academic-department-name">Name</label>
                                <input id="academic-department-name" v-model="form.name" type="text" class="form-control" maxlength="255" required>
                                <div v-if="formErrors.name" class="text-danger fs-sm">@{{ formErrors.name[0] }}</div>
                            </div>
                            <div class="mb-3">
                                <label class="form-label" for="academic-department-code">Code <span class="text-muted">(optional)</span></label>
                                <input id="academic-department-code" v-model="form.code" type="text" class="form-control" maxlength="255">
                                <div v-if="formErrors.code" class="text-danger fs-sm">@{{ formErrors.code[0] }}</div>
                            </div>
                            <div>
                                <label class="form-label" for="academic-department-description">Description <span class="text-muted">(optional)</span></label>
                                <textarea id="academic-department-description" v-model="form.description" class="form-control" rows="3"></textarea>
                                <div v-if="formErrors.description" class="text-danger fs-sm">@{{ formErrors.description[0] }}</div>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-alt-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-primary" :disabled="saving">
                                <span v-if="saving" class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>
                                @{{ form.id ? 'Save changes' : 'Add department' }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

    <script>
        createApp({
            setup() {
                const departments = ref(@json($departments));
                const form = ref({ id: null, name: '', code: '', description: '' });
                const formErrors = ref({});
                const formError = ref('');
                const pageError = ref('');
                const saving = ref(false);

                const modal = () => bootstrap.Modal.getOrCreateInstance(
                    document.getElementById('academic-department-modal')
                );

                const openAdd = () => {
                    form.value = { id: null, name: '', code: '', description: '' };
                    formErrors.value = {};
                    formError.value = '';
                    modal().show();
                };

                const openEdit = (department) => {
                    form.value = {
                        id: department.id,
                        name: department.name,
                        code: department.code || '',
                        description: department.description || ''
                    };
                    formErrors.value = {};
                    formError.value = '';
                    modal().show();
                };

                const save = async () => {
                    if (saving.value) return;
                    saving.value = true;
                    formErrors.value = {};
                    formError.value = '';
                    try {
                        const payload = {
                            name: form.value.name,
                            code: form.value.code || null,
                            description: form.value.description || null
                        };
                        const response = form.value.id
                            ? await axios.put(@json(url('/departments')) + '/' + encodeURIComponent(form.value.id), payload)
                            : await axios.post(@json(route('departments.store')), payload);
                        const department = response.data.department;
                        if (form.value.id) {
                            departments.value = departments.value.map(item => item.id === department.id ? department : item);
                        } else {
                            departments.value.push(department);
                        }
                        departments.value.sort((left, right) => left.name.localeCompare(right.name));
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
                        formError.value = error.response?.data?.message || 'Unable to save the department. Please try again.';
                    } finally {
                        saving.value = false;
                    }
                };

                const confirmDelete = async (department) => {
                    const result = await Swal.fire({
                        title: 'Delete department?',
                        text: `${department.name} can only be deleted if it has no instructors or lessons.`,
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonColor: '#d33',
                        confirmButtonText: 'Delete'
                    });
                    if (!result.isConfirmed) return;

                    pageError.value = '';
                    try {
                        const response = await axios.delete(
                            @json(url('/departments')) + '/' + encodeURIComponent(department.id)
                        );
                        departments.value = departments.value.filter(item => item.id !== department.id);
                        Swal.fire({
                            icon: 'success',
                            title: response.data.message,
                            toast: true,
                            timer: 2500,
                            position: 'top-end',
                            showConfirmButton: false
                        });
                    } catch (error) {
                        pageError.value = error.response?.data?.message || 'Unable to delete the department. Please try again.';
                    }
                };

                onMounted(() => {
                    axios.defaults.headers.common['X-CSRF-TOKEN'] = document
                        .querySelector('meta[name="csrf-token"]')
                        .getAttribute('content');
                });

                return { departments, form, formErrors, formError, pageError, saving, openAdd, openEdit, save, confirmDelete };
            }
        }).mount('#academic-departments');
    </script>
@endsection
