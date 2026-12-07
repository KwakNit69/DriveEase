<?php
/** Controller-supplied view context (static analysis only).
 * @var mixed $customer
 * @var mixed $fullName
 */
?>
<main class="main">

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
                class="btn btn-secondary"
            >
                ← Back
            </a>

            <a
                href="edit-customer.php?id=<?= (int) $customer["customer_id"] ?>"
                class="btn btn-primary"
            >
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

