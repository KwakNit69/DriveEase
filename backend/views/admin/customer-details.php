<?php

/** Controller-supplied view context (static analysis only).
 * @var mixed $customer
 * @var mixed $customerDocs
 * @var mixed $doc
 * @var mixed $docPath
 * @var mixed $fileUrl
 * @var mixed $fullName
 * @var mixed $isImage
 * @var mixed $safePath
 */
?>
<main class="main">
    <section class="form-card" style="margin-bottom:18px">
        <h2>Customer Identity Documents</h2>
        <p>Click an image to enlarge it without leaving this page. PDF files open in the secure document viewer.</p>
        <div style="overflow-x:auto">
            <table style="width:100%">
                <thead>
                    <tr>
                        <th>Document</th>
                        <th>Type</th>
                        <th>Status</th>
                        <th>Preview</th>
                        <th>Review</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($customerDocs as $doc):

                        $docPath = (string) ($doc["file_path"] ?? "");
                        $safePath = str_replace("\\", "/", $docPath);
                        $isImage = (bool) preg_match('/\.(jpe?g|png|webp)$/i', parse_url($safePath, PHP_URL_PATH) ?? "");
                        $fileUrl = "../" . ltrim($safePath, "/");
                    ?>
                        <tr>
                            <td><?= htmlspecialchars($doc["document_name"]) ?></td>
                            <td><?= htmlspecialchars(
                                    $doc["document_type"],
                                ) ?></td>
                            <td><?= htmlspecialchars($doc["status"]) ?></td>
                            <td>
                                <?php if (
                                    $isImage
                                ): ?><button type="button" class="de-document-preview" data-image="<?= htmlspecialchars(
                                                                        $fileUrl,
                                                                        ENT_QUOTES,
                                                                    ) ?>" aria-label="Enlarge identity document" style="border:0;background:transparent;cursor:zoom-in;padding:0"><img src="<?= htmlspecialchars(
                                                                                                                            $fileUrl,
                                                                                                                            ENT_QUOTES,
                                                                                                                        ) ?>" alt="Document thumbnail" style="width:75px;height:55px;object-fit:cover;border-radius:6px"></button>
                                <?php elseif (
                                    preg_match('/\.pdf$/i', $safePath)
                                ): ?><button type="button" class="de-document-preview" data-pdf="<?= htmlspecialchars(
                                                                        $fileUrl,
                                                                        ENT_QUOTES,
                                                                    ) ?>" style="cursor:pointer">View PDF</button>
                                    <?php else: ?>No preview<?php endif; ?></td>
                            <td><a href="documents.php?search=<?= urlencode(
                                                                    $doc["document_name"],
                                                                ) ?>">Review</a></td>
                        </tr>
                    <?php
                    endforeach; ?>
                    <?php if (!$customerDocs): ?><tr>
                            <td colspan="5">No uploaded documents.</td>
                        </tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
    <div id="de-document-modal" role="dialog" aria-modal="true" aria-label="Document preview" hidden style="position:fixed;inset:0;background:rgba(0,0,0,.86);z-index:99999;align-items:center;justify-content:center;padding:32px">
        <button id="de-document-close" type="button" aria-label="Close preview" style="position:absolute;right:24px;top:20px;padding:9px 15px;cursor:pointer;border:0;border-radius:7px">Close ✕</button>
        <img id="de-document-large" alt="Enlarged identity document" style="max-width:95vw;max-height:88vh;object-fit:contain" hidden>
        <iframe id="de-document-pdf" title="PDF document preview" style="width:min(95vw,950px);height:85vh;background:white;border:0" hidden></iframe>
    </div>
    <script>
        (() => {
            const modal = document.getElementById('de-document-modal'),
                img = document.getElementById('de-document-large'),
                pdf = document.getElementById('de-document-pdf'),
                close = document.getElementById('de-document-close');
            let previous = null;

            function hide() {
                modal.hidden = true;
                modal.style.display = 'none';
                img.hidden = true;
                img.removeAttribute('src');
                pdf.hidden = true;
                pdf.removeAttribute('src');
                previous?.focus();
            }
            document.querySelectorAll('.de-document-preview').forEach(button => button.addEventListener('click', () => {
                previous = button;
                img.hidden = true;
                pdf.hidden = true;
                if (button.dataset.image) {
                    img.src = button.dataset.image;
                    img.hidden = false;
                } else {
                    pdf.src = button.dataset.pdf;
                    pdf.hidden = false;
                }
                modal.hidden = false;
                modal.style.display = 'flex';
                close.focus();
            }));
            close.addEventListener('click', hide);
            modal.addEventListener('click', e => {
                if (e.target === modal) hide();
            });
            document.addEventListener('keydown', e => {
                if (!modal.hidden && e.key === 'Escape') hide();
            });
        })();
    </script>

    <div class="page-header">

        <div>

            <h1>
                Customer Details
            </h1>

            <p>
                View complete customer information.
            </p>

        </div>

        <div class="header-actions">

            <a
                href="customers.php"
                class="btn btn-secondary">
                ← Back
            </a>

            <a
                href="edit-customer.php?id=<?= (int) $customer["customer_id"] ?>"
                class="btn btn-primary">
                Edit Customer
            </a>

        </div>

    </div>


    <!-- PROFILE -->

    <div class="profile-card">

        <div class="profile-top">

            <div class="avatar">

                <?= strtoupper(
                    substr($customer["first_name"], 0, 1) . substr($customer["last_name"], 0, 1),
                ) ?>

            </div>

            <div>

                <h2>
                    <?= htmlspecialchars($fullName) ?>
                </h2>

                <p>
                    <?= htmlspecialchars($customer["email"]) ?>
                </p>

                <?php if ($customer["customer_status"] === "Active"): ?>

                    <span class="status status-active">
                        Active Customer
                    </span>

                <?php else: ?>

                    <span class="status status-inactive">
                        Inactive Customer
                    </span>

                <?php endif; ?>

            </div>

        </div>


        <!-- ACCOUNT INFORMATION -->

        <div class="info-section">

            <h3>
                Account Information
            </h3>

            <div class="info-grid">

                <div class="info-item">

                    <div class="info-label">
                        Customer ID
                    </div>

                    <div class="info-value">
                        #<?= (int) $customer["customer_id"] ?>
                    </div>

                </div>

                <div class="info-item">

                    <div class="info-label">
                        User ID
                    </div>

                    <div class="info-value">
                        #<?= (int) $customer["user_id"] ?>
                    </div>

                </div>

                <div class="info-item">

                    <div class="info-label">
                        First Name
                    </div>

                    <div class="info-value">
                        <?= htmlspecialchars($customer["first_name"]) ?>
                    </div>

                </div>

                <div class="info-item">

                    <div class="info-label">
                        Last Name
                    </div>

                    <div class="info-value">
                        <?= htmlspecialchars($customer["last_name"]) ?>
                    </div>

                </div>

                <div class="info-item">

                    <div class="info-label">
                        Email
                    </div>

                    <div class="info-value">
                        <?= htmlspecialchars($customer["email"]) ?>
                    </div>

                </div>

                <div class="info-item">

                    <div class="info-label">
                        Phone
                    </div>

                    <div class="info-value">
                        <?= htmlspecialchars($customer["phone"] ?? "Not provided") ?>
                    </div>

                </div>

                <div class="info-item">

                    <div class="info-label">
                        Account Status
                    </div>

                    <div class="info-value">
                        <?= htmlspecialchars($customer["user_status"]) ?>
                    </div>

                </div>

                <div class="info-item">

                    <div class="info-label">
                        Customer Since
                    </div>

                    <div class="info-value">

                        <?= date("F d, Y", strtotime($customer["customer_created_at"])) ?>

                    </div>

                </div>

            </div>

        </div>


        <!-- PERSONAL INFORMATION -->

        <div class="info-section">

            <h3>
                Personal Information
            </h3>

            <div class="info-grid">

                <div class="info-item">

                    <div class="info-label">
                        Date of Birth
                    </div>

                    <div class="info-value">

                        <?php if (!empty($customer["date_of_birth"])): ?>

                            <?= date("F d, Y", strtotime($customer["date_of_birth"])) ?>

                        <?php else: ?>

                            Not provided

                        <?php endif; ?>

                    </div>

                </div>

                <div class="info-item">

                    <div class="info-label">
                        Emergency Contact
                    </div>

                    <div class="info-value">

                        <?= htmlspecialchars($customer["emergency_contact"] ?? "Not provided") ?>

                    </div>

                </div>

                <div class="info-item full">

                    <div class="info-label">
                        Address
                    </div>

                    <div class="info-value">

                        <?= htmlspecialchars($customer["address"] ?? "Not provided") ?>

                    </div>

                </div>

            </div>

        </div>


        <!-- DRIVER LICENSE -->

        <div class="info-section">

            <h3>
                Driver's License Information
            </h3>

            <div class="info-grid">

                <div class="info-item">

                    <div class="info-label">
                        License Number
                    </div>

                    <div class="info-value">

                        <?= htmlspecialchars($customer["driver_license_no"] ?? "Not provided") ?>

                    </div>

                </div>

                <div class="info-item">

                    <div class="info-label">
                        License Expiry
                    </div>

                    <div class="info-value">

                        <?php if (!empty($customer["license_expiry"])): ?>

                            <?= date("F d, Y", strtotime($customer["license_expiry"])) ?>

                        <?php else: ?>

                            Not provided

                        <?php endif; ?>

                    </div>

                </div>

            </div>

        </div>


        <!-- RECORD INFORMATION -->

        <div class="info-section">

            <h3>
                Record Information
            </h3>

            <div class="info-grid">

                <div class="info-item">

                    <div class="info-label">
                        Created At
                    </div>

                    <div class="info-value">

                        <?= date("F d, Y h:i A", strtotime($customer["customer_created_at"])) ?>

                    </div>

                </div>

                <div class="info-item">

                    <div class="info-label">
                        Last Updated
                    </div>

                    <div class="info-value">

                        <?= date("F d, Y h:i A", strtotime($customer["customer_updated_at"])) ?>

                    </div>

                </div>

            </div>

        </div>

    </div>

</main>