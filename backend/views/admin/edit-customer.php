<?php
/** Controller-supplied view context (static analysis only).
 * @var mixed $customer
 * @var mixed $customerId
 * @var mixed $error
 * @var mixed $errors
 */
?>
<main class="main">

    <div class="page-header">

        <h1>
            Edit Customer
        </h1>

        <p>
            Update the customer's account and personal information.
        </p>

    </div>


    <?php if (!empty($errors)): ?>

        <div class="alert alert-error">

            <strong>
                Please fix the following:
            </strong>

            <ul>

                <?php foreach ($errors as $error): ?>

                    <li>
                        <?= htmlspecialchars($error) ?>
                    </li>

                <?php endforeach; ?>

            </ul>

        </div>

    <?php endif; ?>


    <div class="form-card">

        <form method="POST">


            <!-- ACCOUNT -->

            <div class="form-section">

                <h3>
                    Account Information
                </h3>

                <div class="form-grid">


                    <div class="form-group">

                        <label for="first_name">
                            First Name *
                        </label>

                        <input
                            type="text"
                            id="first_name"
                            name="first_name"
                            maxlength="100"
                            required
                            value="<?= htmlspecialchars($customer["first_name"]) ?>"
                        >

                    </div>


                    <div class="form-group">

                        <label for="last_name">
                            Last Name *
                        </label>

                        <input
                            type="text"
                            id="last_name"
                            name="last_name"
                            maxlength="100"
                            required
                            value="<?= htmlspecialchars($customer["last_name"]) ?>"
                        >

                    </div>


                    <div class="form-group">

                        <label for="email">
                            Email *
                        </label>

                        <input
                            type="email"
                            id="email"
                            name="email"
                            maxlength="150"
                            required
                            value="<?= htmlspecialchars($customer["email"]) ?>"
                        >

                    </div>


                    <div class="form-group">

                        <label for="phone">
                            Phone
                        </label>

                        <input
                            type="text"
                            id="phone"
                            name="phone"
                            maxlength="20"
                            value="<?= htmlspecialchars($customer["phone"] ?? "") ?>"
                        >

                    </div>


                    <div class="form-group">

                        <label for="user_status">
                            Account Status
                        </label>

                        <select
                            id="user_status"
                            name="user_status"
                        >

                            <option
                                value="Active"
                                <?= $customer["user_status"] === "Active" ? "selected" : "" ?>
                            >
                                Active
                            </option>

                            <option
                                value="Inactive"
                                <?= $customer["user_status"] === "Inactive" ? "selected" : "" ?>
                            >
                                Inactive
                            </option>

                        </select>

                    </div>


                    <div class="form-group">

                        <label for="customer_status">
                            Customer Status
                        </label>

                        <select
                            id="customer_status"
                            name="customer_status"
                        >

                            <option
                                value="Active"
                                <?= $customer["customer_status"] === "Active" ? "selected" : "" ?>
                            >
                                Active
                            </option>

                            <option
                                value="Inactive"
                                <?= $customer["customer_status"] === "Inactive" ? "selected" : "" ?>
                            >
                                Inactive
                            </option>

                        </select>

                    </div>

                </div>

            </div>


            <!-- PERSONAL INFORMATION -->

            <div class="form-section">

                <h3>
                    Personal Information
                </h3>

                <div class="form-grid">


                    <div class="form-group">

                        <label for="date_of_birth">
                            Date of Birth
                        </label>

                        <input
                            type="date"
                            id="date_of_birth"
                            name="date_of_birth"
                            value="<?= htmlspecialchars($customer["date_of_birth"] ?? "") ?>"
                        >

                    </div>


                    <div class="form-group">

                        <label for="emergency_contact">
                            Emergency Contact
                        </label>

                        <input
                            type="text"
                            id="emergency_contact"
                            name="emergency_contact"
                            maxlength="150"
                            placeholder="Name / contact number"
                            value="<?= htmlspecialchars($customer["emergency_contact"] ?? "") ?>"
                        >

                    </div>


                    <div class="form-group full">

                        <label for="address">
                            Address
                        </label>

                        <textarea
                            id="address"
                            name="address"
                            maxlength="255"
                        ><?= htmlspecialchars($customer["address"] ?? "") ?></textarea>

                    </div>

                </div>

            </div>


            <!-- LICENSE -->

            <div class="form-section">

                <h3>
                    Driver's License Information
                </h3>

                <div class="form-grid">


                    <div class="form-group">

                        <label for="driver_license_no">
                            Driver's License Number
                        </label>

                        <input
                            type="text"
                            id="driver_license_no"
                            name="driver_license_no"
                            maxlength="50"
                            value="<?= htmlspecialchars($customer["driver_license_no"] ?? "") ?>"
                        >

                    </div>


                    <div class="form-group">

                        <label for="license_expiry">
                            License Expiry
                        </label>

                        <input
                            type="date"
                            id="license_expiry"
                            name="license_expiry"
                            value="<?= htmlspecialchars($customer["license_expiry"] ?? "") ?>"
                        >

                    </div>

                </div>

            </div>


            <!-- ACTIONS -->

            <div class="form-actions">

                <a
                    href="customer-details.php?id=<?= (int) $customerId ?>"
                    class="btn btn-secondary"
                >
                    Cancel
                </a>

                <button
                    type="submit"
                    class="btn btn-primary"
                >
                    Save Changes
                </button>

            </div>


        </form>

    </div>

</main>

