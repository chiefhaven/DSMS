@extends('layouts.backend')

@section('content')
    <div class="bg-body-light">
        <div class="content content-full">
            <h1 class="fs-3 fw-semibold my-2 my-sm-3">System Activities</h1>
        </div>
    </div>

    <div class="content content-full">
        <div id="system-activities-app" class="card border-0 shadow-sm rounded-3 overflow-hidden">
            <div class="card-header bg-white border-bottom py-3 px-4 d-flex align-items-center justify-content-between">
                <h2 class="h6 mb-0 fw-bold">Activity log</h2>
                <button type="button" class="btn btn-sm btn-outline-secondary rounded-2"
                        @click="refreshTable" aria-label="Refresh activities" title="Refresh activities">
                    <i class="fa fa-sync-alt"></i>
                </button>
            </div>
            <div class="card-body p-0 position-relative">
                <div class="alert alert-danger m-3" role="alert" v-if="tableError">@{{ tableError }}</div>
                <div class="table-responsive p-3" v-show="tableReady">
                    <table id="system-activities-table" ref="tableElement"
                           class="table table-hover table-vcenter align-middle mb-0 fs-sm w-100">
                        <thead class="bg-light">
                            <tr class="text-uppercase fs-xs text-muted tracking-wide">
                                <th style="min-width: 20rem;">Activity</th>
                                <th style="min-width: 10rem;">Performed By</th>
                                <th class="text-end" style="min-width: 13rem;">Date &amp; Time</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
                <div class="text-center text-muted py-5" v-if="!tableReady && !tableError">
                    <i class="fa fa-spinner fa-spin me-2" aria-hidden="true"></i>
                    Loading activities...
                </div>
            </div>
        </div>
    </div>

    <script>
        Vue.createApp({
            setup() {
                const { onMounted, onUnmounted, ref } = Vue;
                const tableElement = ref(null);
                const tableReady = ref(false);
                const tableError = ref('');
                let table;

                const refreshTable = () => {
                    table?.ajax.reload(null, false);
                };

                onMounted(() => {
                    table = $(tableElement.value).DataTable({
                        processing: true,
                        serverSide: true,
                        scrollCollapse: true,
                        scrollX: true,
                        ajax: {
                            url: @json(route('system-activities.data')),
                            error: (xhr) => {
                                tableReady.value = false;
                                tableError.value = xhr.status === 401 || xhr.status === 403
                                    ? 'Session expired or access denied. Reload the page.'
                                    : 'Unable to load activities. Reload the page to try again.';
                            },
                            dataSrc: (response) => {
                                tableError.value = '';
                                tableReady.value = true;
                                return response.data;
                            }
                        },
                        columns: [
                            { data: 'description', name: 'description' },
                            { data: 'performed_by', name: 'performed_by', orderable: false, searchable: false },
                            { data: 'created_at', name: 'created_at', className: 'text-end text-muted', searchable: false }
                        ],
                        pageLength: 10,
                        lengthMenu: [10, 25, 50, 100],
                        order: [[2, 'desc']],
                        pagingType: 'simple_numbers',
                        language: {
                            emptyTable: 'No activities found.',
                            zeroRecords: 'No matching activities.'
                        }
                    });
                });

                onUnmounted(() => {
                    table?.destroy();
                });

                return { tableElement, tableReady, tableError, refreshTable };
            }
        }).mount('#system-activities-app');
    </script>
@endsection
