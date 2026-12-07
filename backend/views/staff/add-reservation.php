<?php
/** Controller-supplied view context (static analysis only).
 * @var mixed $customer
 * @var mixed $customers
 * @var mixed $dropoffTimeValue
 * @var mixed $dropoffValue
 * @var mixed $editMode
 * @var mixed $error
 * @var mixed $pickupTimeValue
 * @var mixed $pickupValue
 * @var mixed $reservation
 * @var mixed $reservationStatus
 * @var mixed $selectedCustomer
 * @var mixed $selectedVehicle
 * @var mixed $statuses
 * @var mixed $vehicle
 * @var mixed $vehicles
 */
?>
<main class="main">


    <header class="topbar">

        <div>

            <h1>

                <?= $editMode ? "Edit Reservation" : "New Reservation" ?>

            </h1>

            <p>
                Create and manage customer rental bookings.
            </p>

        </div>

    </header>


    <div class="reservation-form">

        <a
            href="reservations.php"
            class="back-link"
        >
            ← Back to Reservations
        </a>


        <div class="form-card">


            <div class="form-title">

                <h2>
                    Reservation Information
                </h2>

                <p>
                    Select the customer, vehicle and rental period.
                </p>

            </div>


            <?php if ($error): ?>

                <div class="error-box">

                    <?= htmlspecialchars($error) ?>

                </div>

            <?php endif; ?>


            <form method="POST">

                <input
                    type="hidden"
                    name="reservation_id"
                    value="<?= $editMode ? $reservation["reservation_id"] : 0 ?>"
                >


                <div class="form-grid">


                    <!-- CUSTOMER -->

                    <div class="form-group">

                        <label>
                            Customer *
                        </label>

                        <select
                            name="customer_id"
                            class="form-select"
                            required
                        >

                            <option value="">
                                Select Customer
                            </option>


                            <?php foreach ($customers as $customer): ?>

                                <option
                                    value="<?= $customer["customer_id"] ?>"
                                    <?= $selectedCustomer == $customer["customer_id"]
                                      ? "selected"
                                      : "" ?>
                                >

                                    <?= htmlspecialchars(
                                      $customer["first_name"] . " " . $customer["last_name"],
                                    ) ?>

                                    -
                                    <?= htmlspecialchars($customer["email"]) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>


                    <!-- VEHICLE -->

                    <div class="form-group">

                        <label>
                            Vehicle *
                        </label>

                        <select
                            name="vehicle_id"
                            class="form-select"
                            required
                        >

                            <option value="">
                                Select Vehicle
                            </option>


                            <?php foreach ($vehicles as $vehicle): ?>

                                <option
                                    value="<?= $vehicle["vehicle_id"] ?>"
                                    <?= $selectedVehicle == $vehicle["vehicle_id"]
                                      ? "selected"
                                      : "" ?>
                                >

                                    <?= htmlspecialchars($vehicle["vehicle_name"]) ?>

                                    -
                                    ₱<?= number_format($vehicle["daily_rate"], 2) ?>/day

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>


                    <!-- PICKUP -->

                    <div class="form-group">

                        <label>
                            Pick-up Date & Time *
                        </label>

                        <div class="date-grid">

                            <input
                                type="date"
                                name="pickup_date"
                                class="form-input"
                                required
                                value="<?= $pickupValue ?>"
                            >

                            <input
                                type="time"
                                name="pickup_time"
                                class="form-input"
                                required
                                value="<?= $pickupTimeValue ?>"
                            >

                        </div>

                    </div>


                    <!-- DROP OFF -->

                    <div class="form-group">

                        <label>
                            Drop-off Date & Time *
                        </label>

                        <div class="date-grid">

                            <input
                                type="date"
                                name="dropoff_date"
                                class="form-input"
                                required
                                value="<?= $dropoffValue ?>"
                            >

                            <input
                                type="time"
                                name="dropoff_time"
                                class="form-input"
                                required
                                value="<?= $dropoffTimeValue ?>"
                            >

                        </div>

                    </div>


                    <!-- PICKUP LOCATION -->

                    <div class="form-group">

                        <label>
                            Pick-up Location
                        </label>

                        <input
                            type="text"
                            name="pickup_location"
                            class="form-input"
                            placeholder="e.g. DriveEase Office"
                            value="<?= $editMode
                              ? htmlspecialchars($reservation["pickup_location"])
                              : "" ?>"
                        >

                    </div>


                    <!-- DROP OFF LOCATION -->

                    <div class="form-group">

                        <label>
                            Drop-off Location
                        </label>

                        <input
                            type="text"
                            name="dropoff_location"
                            class="form-input"
                            placeholder="e.g. DriveEase Office"
                            value="<?= $editMode
                              ? htmlspecialchars($reservation["dropoff_location"])
                              : "" ?>"
                        >

                    </div>


                    <!-- STATUS -->

                    <div class="form-group">

                        <label>
                            Reservation Status
                        </label>

                        <select
                            name="status"
                            class="form-select"
                        >

                            <?php $statuses = [
                              "Pending",
                              "Confirmed",
                              "For Release",
                              "Active",
                              "Completed",
                              "Cancelled",
                            ]; ?>

                            <?php foreach ($statuses as $reservationStatus): ?>

                                <option
                                    value="<?= $reservationStatus ?>"
                                    <?= ($editMode &&
                                      $reservation["status"] === $reservationStatus) ||
                                    (!$editMode && $reservationStatus === "Pending")
                                      ? "selected"
                                      : "" ?>
                                >

                                    <?= $reservationStatus ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>


                    <div class="form-group">

                        <label>
                            Payment
                        </label>

                        <div class="info-box">

                            <span>
                                Payment is handled at the counter.
                            </span>

                            <strong>
                                ₱ —
                            </strong>

                        </div>

                    </div>


                </div>


                <div class="counter-note">

                    <strong>
                        Counter Payment:
                    </strong>

                    Payment is not processed online.
                    The payment will be recorded by authorized
                    staff/admin at the rental counter.

                </div>


                <div class="form-actions">

                    <a
                        href="reservations.php"
                        class="cancel-btn"
                    >
                        Cancel
                    </a>


                    <button
                        type="submit"
                        class="save-btn"
                    >

                        <?= $editMode ? "Save Changes" : "Create Reservation" ?>

                    </button>

                </div>


            </form>


        </div>


    </div>


</main>

