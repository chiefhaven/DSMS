@canany(['view fee payments', 'view own fee payments', 'review fee payments', 'approve fee payments'])
    <div class="modal fade" id="paymentDetailsModal" tabindex="-1" aria-labelledby="paymentDetailsModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 class="modal-title fs-5 text-white" id="paymentDetailsModalLabel">Payment details</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <dl class="row mb-0">
                        <dt class="col-sm-4">Reference</dt>
                        <dd class="col-sm-8" data-payment-reference></dd>
                        <dt class="col-sm-4">Student</dt>
                        <dd class="col-sm-8" data-payment-student></dd>
                        <dt class="col-sm-4">Amount</dt>
                        <dd class="col-sm-8" data-payment-amount></dd>
                        <dt class="col-sm-4">Payment method</dt>
                        <dd class="col-sm-8" data-payment-method></dd>
                        <dt class="col-sm-4">Entered by</dt>
                        <dd class="col-sm-8" data-payment-entered-by></dd>
                        <dt class="col-sm-4">Date</dt>
                        <dd class="col-sm-8" data-payment-date></dd>
                        <dt class="col-sm-4">Status</dt>
                        <dd class="col-sm-8"><span class="badge bg-secondary" data-payment-status></span></dd>
                        <dt class="col-sm-4">Payment proof</dt>
                        <dd class="col-sm-8">
                            <button type="button" class="btn btn-link p-0 d-none" data-payment-proof-preview-trigger>View proof</button>
                            <a class="d-none" data-payment-proof-file-link target="_blank" rel="noopener">Open proof file</a>
                            <span class="text-muted d-none" data-payment-no-proof>No proof uploaded</span>
                        </dd>
                        <dt class="col-sm-4 d-none" data-payment-rejection-label>Rejection note</dt>
                        <dd class="col-sm-8 d-none" data-payment-rejection-reason></dd>
                    </dl>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-danger" data-payment-reject-trigger>Reject</button>
                    <button type="button" class="btn btn-light" data-payment-close-trigger data-bs-dismiss="modal">Close</button>
                    <form method="POST" action="" data-payment-decision-form>
                        @csrf
                        @method('PATCH')
                        <button type="submit" class="btn btn-primary" data-payment-decision-button></button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="paymentProofPreviewModal" tabindex="-1" aria-labelledby="paymentProofPreviewModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 class="modal-title fs-5 text-white" id="paymentProofPreviewModalLabel">Payment proof</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body text-center">
                    <img class="img-fluid" data-payment-proof-preview alt="Payment proof">
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="paymentRejectModal" tabindex="-1" aria-labelledby="paymentRejectModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content" method="POST" action="" data-payment-reject-form>
                @csrf
                @method('PATCH')
                <div class="modal-header">
                    <h2 class="modal-title fs-5 text-white" id="paymentRejectModalLabel">Reject payment</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <label class="form-label" for="paymentRejectionReason">Note / reason <span class="text-danger">*</span></label>
                    <textarea class="form-control" id="paymentRejectionReason" name="rejection_reason" rows="4" maxlength="2000" required></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger">Reject payment</button>
                </div>
            </form>
        </div>
    </div>

    <div id="payment-workflow-modals-vue-app"></div>

    <script>
        Vue.createApp({
            setup() {
                const { onMounted, onUnmounted } = Vue;
                let cleanup = null;

                const initializePaymentWorkflowModals = () => {
                    const detailsModalElement = document.getElementById('paymentDetailsModal');
                    const rejectModalElement = document.getElementById('paymentRejectModal');
                    const proofModalElement = document.getElementById('paymentProofPreviewModal');
                    if (!detailsModalElement || !rejectModalElement || !proofModalElement) {
                        return null;
                    }

                    const detailsModal = bootstrap.Modal.getOrCreateInstance(detailsModalElement);
                    const rejectModal = bootstrap.Modal.getOrCreateInstance(rejectModalElement);
                    const proofModal = bootstrap.Modal.getOrCreateInstance(proofModalElement);
                    const decisionForm = detailsModalElement.querySelector('[data-payment-decision-form]');
                    const decisionButton = detailsModalElement.querySelector('[data-payment-decision-button]');
                    const rejectTrigger = detailsModalElement.querySelector('[data-payment-reject-trigger]');
                    const closeTrigger = detailsModalElement.querySelector('[data-payment-close-trigger]');
                    const proofPreviewTrigger = detailsModalElement.querySelector('[data-payment-proof-preview-trigger]');
                    const proofImage = proofModalElement.querySelector('[data-payment-proof-preview]');
                    const rejectForm = rejectModalElement.querySelector('[data-payment-reject-form]');
                    const rejectionReason = rejectForm.querySelector('[name="rejection_reason"]');
                    const listeners = [];
                    let activePaymentTrigger = null;
                    let showRejectAfterDetails = false;
                    let showProofAfterDetails = false;
                    let returnToDetailsAfterProof = false;

                    const addListener = (target, type, handler) => {
                        target.addEventListener(type, handler);
                        listeners.push([target, type, handler]);
                    };

                    const hideDetails = () => detailsModal.hide();
                    const hideReject = () => rejectModal.hide();
                    const hideProof = () => proofModal.hide();

                    detailsModalElement.querySelectorAll('[data-bs-dismiss="modal"]').forEach((button) => {
                        addListener(button, 'click', hideDetails);
                    });
                    rejectModalElement.querySelectorAll('[data-bs-dismiss="modal"]').forEach((button) => {
                        addListener(button, 'click', hideReject);
                    });
                    proofModalElement.querySelectorAll('[data-bs-dismiss="modal"]').forEach((button) => {
                        addListener(button, 'click', hideProof);
                    });

                    const detailsHidden = () => {
                        if (showRejectAfterDetails) {
                            showRejectAfterDetails = false;
                            rejectModal.show();
                        } else if (showProofAfterDetails) {
                            showProofAfterDetails = false;
                            proofModal.show();
                        }
                    };
                    addListener(detailsModalElement, 'hidden.bs.modal', detailsHidden);

                    const proofHidden = () => {
                        proofImage.removeAttribute('src');
                        if (returnToDetailsAfterProof) {
                            returnToDetailsAfterProof = false;
                            detailsModal.show();
                        }
                    };
                    addListener(proofModalElement, 'hidden.bs.modal', proofHidden);

                    const rejectShown = () => {
                        rejectionReason.value = '';
                        rejectionReason.setCustomValidity('');
                    };
                    addListener(rejectModalElement, 'show.bs.modal', rejectShown);

                    const showProof = () => {
                        const proofUrl = proofPreviewTrigger.dataset.proofUrl;
                        if (!proofUrl) return;
                        proofImage.src = proofUrl;
                        showProofAfterDetails = true;
                        returnToDetailsAfterProof = true;
                        detailsModal.hide();
                    };
                    addListener(proofPreviewTrigger, 'click', showProof);

                    const showReject = () => {
                        if (!activePaymentTrigger) return;
                        rejectForm.action = activePaymentTrigger.dataset.rejectUrl;
                        showRejectAfterDetails = true;
                        detailsModal.hide();
                    };
                    addListener(rejectTrigger, 'click', showReject);

                    const validateReject = (event) => {
                        if (!rejectionReason.value.trim()) {
                            event.preventDefault();
                            rejectionReason.setCustomValidity('Please provide a rejection note.');
                            rejectionReason.reportValidity();
                        } else {
                            rejectionReason.setCustomValidity('');
                        }
                    };
                    addListener(rejectForm, 'submit', validateReject);

                    const openPaymentDetails = (event) => {
                        const trigger = event.target.closest('.payment-details-trigger');
                        if (!trigger) return;
                        activePaymentTrigger = trigger;

                        detailsModalElement.querySelector('[data-payment-reference]').textContent = trigger.dataset.transactionId;
                        detailsModalElement.querySelector('[data-payment-student]').textContent = trigger.dataset.studentName;
                        detailsModalElement.querySelector('[data-payment-amount]').textContent = trigger.dataset.amount;
                        detailsModalElement.querySelector('[data-payment-method]').textContent = trigger.dataset.paymentMethod;
                        detailsModalElement.querySelector('[data-payment-entered-by]').textContent = trigger.dataset.enteredBy;
                        detailsModalElement.querySelector('[data-payment-date]').textContent = trigger.dataset.date;
                        detailsModalElement.querySelector('[data-payment-status]').textContent = trigger.dataset.status;

                        const proofPreview = detailsModalElement.querySelector('[data-payment-proof-preview-trigger]');
                        const proofFileLink = detailsModalElement.querySelector('[data-payment-proof-file-link]');
                        const noProof = detailsModalElement.querySelector('[data-payment-no-proof]');
                        const hasProof = Boolean(trigger.dataset.proofUrl);
                        const isImageProof = trigger.dataset.proofImage === 'true';
                        proofPreview.classList.toggle('d-none', !hasProof || !isImageProof);
                        proofPreview.dataset.proofUrl = trigger.dataset.proofUrl || '';
                        proofFileLink.href = trigger.dataset.proofUrl || '#';
                        proofFileLink.classList.toggle('d-none', !hasProof || isImageProof);
                        noProof.classList.toggle('d-none', hasProof);

                        const rejectionReasonRow = detailsModalElement.querySelector('[data-payment-rejection-reason]');
                        const rejectionReasonLabel = detailsModalElement.querySelector('[data-payment-rejection-label]');
                        const hasRejectionReason = Boolean(trigger.dataset.rejectionReason);
                        rejectionReasonRow.textContent = trigger.dataset.rejectionReason || '';
                        rejectionReasonRow.classList.toggle('d-none', !hasRejectionReason);
                        rejectionReasonLabel.classList.toggle('d-none', !hasRejectionReason);

                        const action = trigger.dataset.paymentAction;
                        rejectTrigger.classList.toggle('d-none', action === 'details');
                        decisionButton.classList.toggle('d-none', action === 'details');
                        closeTrigger.classList.toggle('d-none', action !== 'details');
                        if (action === 'review') {
                            decisionForm.action = trigger.dataset.reviewUrl;
                            decisionButton.textContent = 'Mark reviewed';
                            decisionButton.className = 'btn btn-primary';
                        } else if (action === 'approve') {
                            decisionForm.action = trigger.dataset.approveUrl;
                            decisionButton.textContent = 'Approve payment';
                            decisionButton.className = 'btn btn-success';
                        }

                        detailsModal.show();
                    };
                    addListener(document, 'click', openPaymentDetails);

                    return () => {
                        listeners.forEach(([target, type, handler]) => {
                            target.removeEventListener(type, handler);
                        });
                    };
                };

                onMounted(() => {
                    cleanup = initializePaymentWorkflowModals();
                });

                onUnmounted(() => {
                    if (cleanup) {
                        cleanup();
                    }
                });
            }
        }).mount('#payment-workflow-modals-vue-app');
    </script>
@endcanany
