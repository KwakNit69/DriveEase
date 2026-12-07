<?php
/** Controller-supplied view context (static analysis only).
 * @var mixed $rentalDays
 * @var mixed $reservation
 * @var mixed $reservationId
 * @var mixed $reservationNumber
 * @var mixed $s
 * @var mixed $statusClass
 * @var mixed $statuses
 */
?>
<main class="main"><div style="margin:12px 0"><a class="btn btn-secondary" href="propose-replacement.php?id=<?= (int) $reservation[
  "reservation_id"
] ?>">Offer Replacement Vehicle</a></div>


    <header class="topbar">

        <div>

            <h1>
                Reservation Details
            </h1>

            <p>
                View and manage this reservation.
            </p>

        </div>

    </header>


    <a
        href="reservations.php"
        class="back-link"
    >
        ← Back to Reservations
    </a>


    <!-- HEADER -->

    <div class="reservation-header">

        <div>

            <h1>

                <?= $reservationNumber ?>

                <span
                    class="status <?= $statusClass ?>"
                >

                    <?= htmlspecialchars($reservation["status"]) ?>

                </span>

            </h1>

            <p>

                Created on

                <?= date("M d, Y h:i A", strtotime($reservation["created_at"])) ?>

            </p>

        </div>


        <div class="header-actions">

            <a
                href="add-reservation.php?edit=<?= $reservationId ?>"
                class="edit-btn"
            >
                Edit Reservation
            </a>

        </div>

    </div>


    <div class="details-grid">


        <!-- CUSTOMER -->

        <div class="card">

            <h2>
                Customer Information
            </h2>


            <div class="customer-box">

                <div class="customer-avatar">
                    👤
                </div>


                <div>

                    <strong>
                        <?= htmlspecialchars($reservation["customer_name"]) ?>
                    </strong>

                    <span>
                        <?= htmlspecialchars($reservation["customer_email"]) ?>
                    </span>

                    <span>
                        <?= htmlspecialchars($reservation["customer_phone"] ?? "-") ?>
                    </span>

                </div>

            </div>


            <div class="info-list">


                <div class="info-row">

                    <span>
                        Address
                    </span>

                    <strong>
                        <?= htmlspecialchars($reservation["address"] ?? "-") ?>
                    </strong>

                </div>


                <div class="info-row">

                    <span>
                        Driver's License
                    </span>

                    <strong>
                        <?= htmlspecialchars($reservation["driver_license_no"] ?? "-") ?>
                    </strong>

                </div>


                <div class="info-row">

                    <span>
                        License Expiry
                    </span>

                    <strong>

                        <?= !empty($reservation["license_expiry"])
                          ? date("M d, Y", strtotime($reservation["license_expiry"]))
                          : "-" ?>

                    </strong>

                </div>


            </div>

        </div>


        <!-- VEHICLE -->

        <div class="card">

            <h2>
                Vehicle Information
            </h2>


            <div class="vehicle-box">


                <?php if (!empty($reservation["image_path"])): ?>

                    <img
                        src="../<?= htmlspecialchars($reservation["image_path"]) ?>"
                        class="vehicle-image"
                        alt="Vehicle"
                    >

                <?php else: ?>

                    <div
                        class="vehicle-placeholder"
                    >
                        <span class="de-icon de-icon-car" aria-hidden="true"></span>
                    </div>

                <?php endif; ?>


                <div>

                    <strong>
                        <?= htmlspecialchars($reservation["vehicle_name"]) ?>
                    </strong>

                    <span>

                        <?= htmlspecialchars($reservation["category_name"]) ?>

                    </span>

                    <span>

                        Plate:
                        <?= htmlspecialchars($reservation["plate_number"]) ?>

                    </span>

                </div>

            </div>


            <div class="info-list">


                <div class="info-row">

                    <span>
                        Transmission
                    </span>

                    <strong>
                        <?= htmlspecialchars($reservation["transmission"]) ?>
                    </strong>

                </div>


                <div class="info-row">

                    <span>
                        Fuel
                    </span>

                    <strong>
                        <?= htmlspecialchars($reservation["fuel_type"]) ?>
                    </strong>

                </div>


                <div class="info-row">

                    <span>
                        Daily Rate
                    </span>

                    <strong>

                        ₱<?= number_format($reservation["daily_rate"], 2) ?>

                    </strong>

                </div>


            </div>

        </div>


        <!-- RENTAL INFORMATION -->

        <div class="card">

            <h2>
                Rental Information
            </h2>


            <div class="info-list">


                <div class="info-row">

                    <span>
                        Pick-up
                    </span>

                    <strong>

                        <?= date("M d, Y", strtotime($reservation["pickup_date"])) ?>

                        <br>

                        <?= date("h:i A", strtotime($reservation["pickup_date"])) ?>

                    </strong>

                </div>


                <div class="info-row">

                    <span>
                        Drop-off
                    </span>

                    <strong>

                        <?= date("M d, Y", strtotime($reservation["dropoff_date"])) ?>

                        <br>

                        <?= date("h:i A", strtotime($reservation["dropoff_date"])) ?>

                    </strong>

                </div>


                <div class="info-row">

                    <span>
                        Duration
                    </span>

                    <strong>

                        <?= $rentalDays ?>

                        <?= $rentalDays === 1 ? "Day" : "Days" ?>

                    </strong>

                </div>


                <div class="info-row">

                    <span>
                        Pick-up Location
                    </span>

                    <strong>

                        <?= htmlspecialchars($reservation["pickup_location"] ?? "-") ?>

                    </strong>

                </div>


                <div class="info-row">

                    <span>
                        Drop-off Location
                    </span>

                    <strong>

                        <?= htmlspecialchars($reservation["dropoff_location"] ?? "-") ?>

                    </strong>

                </div>


            </div>


            <div class="total-box">

                <span>
                    Total Rental Amount
                </span>

                <strong>

                    ₱<?= number_format($reservation["total_amount"], 2) ?>

                </strong>

            </div>


            <div class="payment-note">

                <strong>
                    Payment at Counter
                </strong>

                <br>

                Payment is collected and recorded at
                the rental counter. No online payment
                is processed through this reservation page.

            </div>

        </div>


        <!-- STATUS -->

        <div class="card">

            <h2>
                Reservation Status
            </h2>


            <div class="info-row">

                <span>
                    Current Status
                </span>

                <strong>
                    <?= htmlspecialchars($reservation["status"]) ?>
                </strong>

            </div>


            <form
                method="POST"
                class="status-form"
            >

                <select
                    name="status"
                >

                    <?php $statuses = [
                      "Pending",
                      "Confirmed",
                      "For Release",
                      "Active",
                      "Completed",
                      "Cancelled",
                    ]; ?>

                    <?php foreach ($statuses as $s): ?>

                        <option
                            value="<?= $s ?>"
                            <?= $reservation["status"] === $s ? "selected" : "" ?>
                        >

                            <?= $s ?>

                        </option>

                    <?php endforeach; ?>

                </select>


                <button
                    type="submit"
                    name="update_status"
                    value="1"
                >
                    Update
                </button>

            </form>


        </div>


    </div>


</main>

