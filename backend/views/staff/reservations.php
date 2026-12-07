<?php
/** Controller-supplied view context (static analysis only).
 * @var mixed $dateRange
 * @var mixed $reservation
 * @var mixed $reservationNumber
 * @var mixed $reservations
 * @var mixed $search
 * @var mixed $status
 * @var mixed $statusClass
 */
?>
<main class="main">


    <header class="topbar">

        <div>

            <h1>
                Reservation Management
            </h1>

            <p>
                Manage customer rental reservations.
            </p>

        </div>


        <div class="admin-profile">

            <div class="notification">
                <span class="de-icon de-icon-bell" aria-hidden="true"></span>
            </div>

            <div class="avatar">

                <?= strtoupper(substr($_SESSION["first_name"], 0, 1)) ?>

            </div>

            <div class="profile-info">

                <strong>

                    <?= htmlspecialchars($_SESSION["first_name"]) ?>

                    <?= htmlspecialchars($_SESSION["last_name"]) ?>

                </strong>

                <small>
                    Staff
                </small>

            </div>

        </div>

    </header>


    <!-- PAGE HEADER -->

    <div class="page-header">

        <div>

            <h1>
                Reservations
            </h1>

            <p>
                View, create and manage rental reservations.
            </p>

        </div>


        <a
            href="add-reservation.php"
            class="primary-btn"
        >
            + New Reservation
        </a>

    </div>


    <!-- FILTER -->

    <div class="filter-card">

        <form
            method="GET"
            class="filter-form"
        >

            <input
                type="text"
                name="search"
                class="input"
                placeholder="Search reservations..."
                value="<?= htmlspecialchars($search) ?>"
            >


            <select
                name="status"
                class="input"
            >

                <option value="">
                    All Status
                </option>

                <option
                    value="Pending"
                    <?= $status === "Pending" ? "selected" : "" ?>
                >
                    Pending
                </option>

                <option
                    value="Confirmed"
                    <?= $status === "Confirmed" ? "selected" : "" ?>
                >
                    Confirmed
                </option>

                <option
                    value="For Release"
                    <?= $status === "For Release" ? "selected" : "" ?>
                >
                    For Release
                </option>

                <option
                    value="Active"
                    <?= $status === "Active" ? "selected" : "" ?>
                >
                    Active
                </option>

                <option
                    value="Completed"
                    <?= $status === "Completed" ? "selected" : "" ?>
                >
                    Completed
                </option>

                <option
                    value="Cancelled"
                    <?= $status === "Cancelled" ? "selected" : "" ?>
                >
                    Cancelled
                </option>

            </select>


            <select
                name="date_range"
                class="input"
            >

                <option value="">
                    Date Range
                </option>

                <option
                    value="today"
                    <?= $dateRange === "today" ? "selected" : "" ?>
                >
                    Today
                </option>

                <option
                    value="this_week"
                    <?= $dateRange === "this_week" ? "selected" : "" ?>
                >
                    This Week
                </option>

                <option
                    value="this_month"
                    <?= $dateRange === "this_month" ? "selected" : "" ?>
                >
                    This Month
                </option>

            </select>


            <button
                type="submit"
                class="filter-btn"
            >
                Search
            </button>


            <?php if ($search !== "" || $status !== "" || $dateRange !== ""): ?>

                <a
                    href="reservations.php"
                    class="reset-btn"
                >
                    Reset
                </a>

            <?php endif; ?>

        </form>

    </div>


    <!-- TABLE -->

    <div class="table-card">


        <?php if (empty($reservations)): ?>

            <div class="empty-table">

                <div class="icon">
                    <span class="de-icon de-icon-calendar" aria-hidden="true"></span>
                </div>

                <strong>
                    No reservations found
                </strong>

                <p>
                    Create a reservation to get started.
                </p>

            </div>

        <?php else: ?>


            <div class="table-wrapper">

                <table>

                    <thead>

                        <tr>

                            <th>
                                Ref. No.
                            </th>

                            <th>
                                Customer
                            </th>

                            <th>
                                Vehicle
                            </th>

                            <th>
                                Date Range
                            </th>

                            <th>
                                Amount
                            </th>

                            <th>
                                Status
                            </th>

                            <th>
                                Actions
                            </th>

                        </tr>

                    </thead>


                    <tbody>


                    <?php foreach ($reservations as $reservation): ?>


                        <?php
                        $reservationNumber =
                          "#RES-" . str_pad($reservation["reservation_id"], 3, "0", STR_PAD_LEFT);

                        $statusClass =
                          "status-" . strtolower(str_replace(" ", "-", $reservation["status"]));
                        ?>


                        <tr>


                            <td>

                                <span
                                    class="reservation-number"
                                >
                                    <?= $reservationNumber ?>
                                </span>

                            </td>


                            <td>

                                <div
                                    class="customer-name"
                                >

                                    <?= htmlspecialchars($reservation["customer_name"]) ?>

                                </div>

                                <div
                                    class="customer-email"
                                >

                                    <?= htmlspecialchars($reservation["customer_email"]) ?>

                                </div>

                            </td>


                            <td>

                                <div
                                    class="vehicle-name"
                                >

                                    <?= htmlspecialchars($reservation["vehicle_name"]) ?>

                                </div>

                                <div
                                    class="plate"
                                >

                                    <?= htmlspecialchars($reservation["plate_number"]) ?>

                                </div>

                            </td>


                            <td>

                                <div
                                    class="date-range"
                                >

                                    <?= date("M d, Y", strtotime($reservation["pickup_date"])) ?>

                                    <br>

                                    to

                                    <?= date("M d, Y", strtotime($reservation["dropoff_date"])) ?>

                                </div>

                            </td>


                            <td>

                                <span
                                    class="amount"
                                >

                                    ₱<?= number_format($reservation["total_amount"], 2) ?>

                                </span>

                            </td>


                            <td>

                                <span
                                    class="
                                        reservation-status
                                        <?= $statusClass ?>
                                    "
                                >

                                    <?= htmlspecialchars($reservation["status"]) ?>

                                </span>

                            </td>


                            <td>

                                <div class="actions">

                                    <a
                                        href="reservation-details.php?id=<?= $reservation[
                                          "reservation_id"
                                        ] ?>"
                                        class="action-btn"
                                        title="View"
                                    >
                                        <span class="de-icon de-icon-eye" aria-hidden="true"></span>
                                    </a>

                                    <a
                                        href="add-reservation.php?edit=<?= $reservation[
                                          "reservation_id"
                                        ] ?>"
                                        class="action-btn"
                                        title="Edit"
                                    >
                                        <span class="de-icon de-icon-edit" aria-hidden="true"></span>
                                    </a>

                                </div>

                            </td>


                        </tr>


                    <?php endforeach; ?>


                    </tbody>

                </table>

            </div>


        <?php endif; ?>


    </div>


</main>

