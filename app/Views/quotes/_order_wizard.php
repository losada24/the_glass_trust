<!-- "Pass to order" wizard. Admins/users: 1 Order cut · 2 Acknowledgement · 3 Signature · 4 Order. Dealers: Signature only (it sends the quote to production). -->
<div class="modal fade gt-form-modal gt-wizard" id="gtOrderModal" tabindex="-1" aria-hidden="true" data-base="<?= site_url('quotes') ?>">
    <div class="modal-dialog modal-dialog-centered modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title">Pass to order</h5>
                    <div class="text-muted small" id="woSub">&nbsp;</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <ol class="gt-steps" id="woSteps">
                <li data-s="cut"><span>1</span><b>Order cut</b></li>
                <li data-s="ack"><span>2</span><b>Send acknowledgement</b></li>
                <li data-s="sign"><span>3</span><b>Signature</b></li>
                <li data-s="order"><span>4</span><b>Order</b></li>
            </ol>

            <div class="modal-body">
                <div class="gt-wo-loading" id="woLoading"><span class="spinner-border spinner-border-sm me-2"></span>Loading…</div>
                <div class="gt-qwarn" id="woError" hidden></div>

                <!-- Step 1: cut list -->
                <section data-step="cut" hidden>
                    <div class="gt-wo-tools">
                        <p class="mb-0 text-muted">Every glass piece with its drawing, measures, ID and description. Print it for the shop floor.</p>
                        <div class="ms-auto d-flex gap-2">
                            <a href="#" class="btn btn-light" id="woOpenCut" target="_blank" rel="noopener"><i class="bi bi-box-arrow-up-right me-1"></i>Open</a>
                            <button type="button" class="btn btn-gt" id="woPrintCut"><i class="bi bi-printer me-1"></i>Print order cut</button>
                        </div>
                    </div>
                    <iframe id="woFrame" class="gt-wo-frame" title="Order cut list"></iframe>
                </section>

                <!-- Step 2: acknowledgement PDF emailed to the customer -->
                <section data-step="ack" hidden>
                    <div class="gt-wo-status" id="woAckStatus"></div>
                    <div class="row g-3">
                        <div class="col-lg-5">
                            <div class="gt-wo-offmail" id="woAckMailOff" hidden><i class="bi bi-envelope-slash"></i>
                                <div><strong>Email is not configured</strong><span>Set up the sender in <a href="<?= site_url('settings') ?>#email">Settings → Email</a>, or download the PDF and send it yourself.</span></div>
                            </div>
                            <div id="woAckForm">
                                <label class="form-label" for="woAckTo">Customer email</label>
                                <input type="email" class="form-control" id="woAckTo" maxlength="190" placeholder="customer@example.com">
                                <label class="form-label mt-3" for="woAckCc">CC <span class="text-muted text-lowercase">(optional)</span></label>
                                <input type="email" class="form-control" id="woAckCc" maxlength="190">
                                <label class="form-label mt-3" for="woAckMsg">Message <span class="text-muted text-lowercase">(optional)</span></label>
                                <textarea class="form-control" id="woAckMsg" rows="5" maxlength="3000"></textarea>
                                <button type="button" class="btn btn-gt w-100 mt-3" id="woAckSend"><i class="bi bi-send me-1"></i><span>Send acknowledgement</span></button>
                            </div>
                            <a href="#" class="btn btn-light w-100 mt-2" id="woAckDownload"><i class="bi bi-file-earmark-pdf me-1"></i>Download PDF</a>
                        </div>
                        <div class="col-lg-7">
                            <iframe id="woAckFrame" class="gt-wo-frame gt-wo-pdf" title="Order acknowledgement PDF"></iframe>
                        </div>
                    </div>
                </section>

                <!-- Step 3: signature -->
                <section data-step="sign" hidden>
                    <div class="gt-wo-status" id="woSignStatus"></div>

                    <!-- After signing: details printed on the quote's "Accepted by / PO reference / Date" lines -->
                    <div class="gt-wo-acc" id="woAcc" hidden>
                        <div class="gt-wo-acc-head">
                            <i class="bi bi-ui-checks"></i>
                            <div>
                                <strong>Acceptance details</strong>
                                <span id="woAccSummary"></span>
                            </div>
                            <div class="ms-auto d-flex gap-2">
                                <a href="#" class="btn btn-light btn-sm" id="woAccPrint" target="_blank" rel="noopener"><i class="bi bi-printer me-1"></i>Print quote</a>
                                <button type="button" class="btn btn-gt btn-sm" id="woAccToggle"><i class="bi bi-pencil-square me-1"></i><span>Fill acceptance details</span></button>
                            </div>
                        </div>
                        <div class="row g-3 mt-1" id="woAccForm" hidden>
                            <div class="col-md-5">
                                <label class="form-label" for="woAccName">Accepted by (name)</label>
                                <input class="form-control" id="woAccName" maxlength="120" autocomplete="off">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="woAccRef">PO / reference</label>
                                <input class="form-control" id="woAccRef" maxlength="120" autocomplete="off" placeholder="Customer PO or job #">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label" for="woAccDate">Date</label>
                                <input type="date" class="form-control" id="woAccDate">
                            </div>
                            <div class="col-12 d-flex justify-content-end gap-2">
                                <button type="button" class="btn btn-light" id="woAccCancel">Cancel</button>
                                <button type="button" class="btn btn-gt" id="woAccSave"><i class="bi bi-check2 me-1"></i>Save details</button>
                            </div>
                        </div>
                    </div>

                    <div class="gt-seg mb-3" role="tablist" id="woSignTabs" data-staff-only>
                        <label><input type="radio" name="wo_mode" value="here" checked><span><i class="bi bi-pen"></i>Sign here</span></label>
                        <label><input type="radio" name="wo_mode" value="email"><span><i class="bi bi-envelope-paper"></i>Send to sign by email</span></label>
                    </div>

                    <!-- digital, on this screen -->
                    <div id="woPaneHere">
                        <div class="row g-3">
                            <div class="col-lg-5">
                                <label class="form-label" for="woName">Name of the person who signs</label>
                                <input class="form-control" id="woName" maxlength="120" autocomplete="off">
                                <label class="gt-wo-accept mt-3"><input type="checkbox" id="woAccept"><span>The customer reviewed the cut list and the quote, and accepts them.</span></label>
                                <button type="button" class="btn btn-gt w-100 mt-3" id="woSaveSig" disabled><i class="bi bi-check2-circle me-1"></i><span>Save signature</span></button>
                            </div>
                            <div class="col-lg-7">
                                <label class="form-label">Signature</label>
                                <canvas class="gt-wo-canvas" id="woCanvas" aria-label="Signature box"></canvas>
                                <div class="d-flex justify-content-between mt-1">
                                    <span class="text-muted small">Draw with a finger, a pen or the mouse.</span>
                                    <button type="button" class="btn btn-link btn-sm p-0 gt-reset" id="woClearSig">Clear</button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- by email -->
                    <div id="woPaneEmail" hidden>
                        <div class="gt-wo-offmail" id="woMailOff" hidden><i class="bi bi-envelope-slash"></i>
                            <div><strong>Email is not configured</strong><span>Set up the sender in <a href="<?= site_url('settings') ?>#email">Settings → Email</a> to send signature requests.</span></div>
                        </div>
                        <div class="row g-3" id="woMailForm">
                            <div class="col-md-6">
                                <label class="form-label" for="woTo">Customer email</label>
                                <input type="email" class="form-control" id="woTo" maxlength="190" placeholder="customer@example.com">
                                <div class="form-text">They get a personal link to review the cut list and sign from their phone. It works for 14 days.</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="woMsg">Message <span class="text-muted text-lowercase">(optional)</span></label>
                                <textarea class="form-control" id="woMsg" rows="3" maxlength="3000"></textarea>
                            </div>
                            <div class="col-12 d-flex gap-2 align-items-center">
                                <button type="button" class="btn btn-gt" id="woSendReq"><i class="bi bi-send me-1"></i><span>Send for signature</span></button>
                                <button type="button" class="btn btn-light" id="woCheck" hidden><i class="bi bi-arrow-repeat me-1"></i>Check status</button>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- Step 4: order -->
                <section data-step="order" hidden>
                    <div class="gt-wo-sum" id="woSummary"></div>
                    <!-- Files attached to the quote (drawings, customer PO, photos...). Not on quotes that came from the API. -->
                    <div class="gt-wo-files" id="woFiles" hidden>
                        <div class="gt-wo-files-head">
                            <i class="bi bi-paperclip"></i>
                            <div><strong>Attachments</strong><span id="woFilesHint">Optional. They show in the quote and in the order.</span></div>
                            <label class="btn btn-light btn-sm ms-auto mb-0 text-nowrap flex-shrink-0" id="woFilesPick"><i class="bi bi-upload me-1"></i><span>Attach files</span><input type="file" id="woFilesInput" multiple hidden></label>
                        </div>
                        <ul class="gt-wo-files-list" id="woFilesList"></ul>
                    </div>
                    <div class="gt-wo-actions">
                        <button type="button" class="btn btn-gt btn-lg" id="woCreate"><i class="bi bi-box-seam me-2"></i>Create order</button>
                        <button type="button" class="btn btn-light" id="woSkip" hidden><i class="bi bi-pen-fill me-1 text-muted"></i>Pass without signature</button>
                    </div>
                    <div class="gt-wo-note" id="woNote"></div>
                </section>

                <!-- Done -->
                <section data-step="done" hidden>
                    <div class="gt-wo-done">
                        <div class="gt-wo-done-ic"><i class="bi bi-check-lg"></i></div>
                        <h4 id="woDoneTitle">Order created</h4>
                        <p class="text-muted mb-4" id="woDoneText"></p>
                        <a href="<?= site_url('orders') ?>" class="btn btn-gt" id="woDoneOrders">Go to orders</a>
                        <button type="button" class="btn btn-light" id="woDoneClose">Close</button>
                    </div>
                </section>
            </div>

            <div class="modal-footer" id="woFooter">
                <button type="button" class="btn btn-light me-auto" id="woBack"><i class="bi bi-arrow-left me-1"></i>Back</button>
                <span class="text-muted small" id="woNextHint"></span>
                <button type="button" class="btn btn-gt" id="woNext">Next<i class="bi bi-arrow-right ms-1"></i></button>
            </div>
        </div>
    </div>
</div>
<style>
.gt-wo-files { max-width: 520px; margin: 0 auto 20px; padding: 12px 16px; border: 1px dashed var(--gt-border); border-radius: 16px; }
.gt-wo-files-head { display: flex; align-items: center; gap: 10px; }
.gt-wo-files-head > i { font-size: 1.2rem; color: var(--gt-muted); }
.gt-wo-files-head strong { display: block; }
.gt-wo-files-head span { display: block; color: var(--gt-muted); font-size: .82rem; }
.gt-wo-files-list { list-style: none; margin: 8px 0 0; padding: 0; }
.gt-wo-files-list:empty { display: none; }
.gt-wo-files-list li { display: flex; align-items: center; gap: 8px; padding: 6px 0; border-top: 1px solid var(--gt-border); font-size: .9rem; }
.gt-wo-files-list li a { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.gt-wo-files-list li small { color: var(--gt-muted); white-space: nowrap; }
</style>
