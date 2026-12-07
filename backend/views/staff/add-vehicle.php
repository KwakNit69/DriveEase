<?php
/** Controller-supplied view context (static analysis only).
 * @var mixed $cat
 * @var mixed $categories
 * @var mixed $error
 * @var mixed $errors
 * @var mixed $fuel
 * @var mixed $fuelTypes
 * @var mixed $validStatuses
 * @var mixed $vehicle
 * @var mixed $vehicleStatus
 */
?>
<main class="main">


    <div class="page-header">

        <h1>
            Add Vehicle
        </h1>

        <p>
            Add a new vehicle to the DriveEase rental fleet.
        </p>

    </div>


    <!-- =================================================
         ERRORS
    ================================================== -->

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


    <!-- =================================================
         FORM
    ================================================== -->

    <div class="form-card">

        <form
            method="POST"
            enctype="multipart/form-data"
        >


            <!-- =================================================
                 BASIC INFORMATION
            ================================================== -->

            <div class="form-section">

                <h3>
                    Vehicle Information
                </h3>


                <div class="form-grid">


                    <div class="form-group">

                        <label for="vehicle_name">
                            Vehicle Name *
                        </label>

                        <input
                            type="text"
                            id="vehicle_name"
                            name="vehicle_name"
                            maxlength="100"
                            required
                            placeholder="e.g. Toyota Vios"
                            value="<?= htmlspecialchars($vehicle["vehicle_name"]) ?>"
                        >

                    </div>


                    <div class="form-group">

                        <label for="category_id">
                            Category *
                        </label>

                        <select
                            id="category_id"
                            name="category_id"
                            required
                        >

                            <option value="">
                                Select Category
                            </option>


                            <?php foreach ($categories as $cat): ?>

                                <option
                                    value="<?= (int) $cat["category_id"] ?>"
                                    <?= (string) $vehicle["category_id"] ===
                                    (string) $cat["category_id"]
                                      ? "selected"
                                      : "" ?>
                                >

                                    <?= htmlspecialchars($cat["category_name"]) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>


                    <div class="form-group">

                        <label for="brand">
                            Brand
                        </label>

                        <input
                            type="text"
                            id="brand"
                            name="brand"
                            maxlength="50"
                            placeholder="e.g. Toyota"
                            value="<?= htmlspecialchars($vehicle["brand"]) ?>"
                        >

                    </div>


                    <div class="form-group">

                        <label for="model">
                            Model
                        </label>

                        <input
                            type="text"
                            id="model"
                            name="model"
                            maxlength="50"
                            placeholder="e.g. 1.3 XLE"
                            value="<?= htmlspecialchars($vehicle["model"]) ?>"
                        >

                    </div>


                    <div class="form-group">

                        <label for="year">
                            Year
                        </label>

                        <input
                            type="number"
                            id="year"
                            name="year"
                            min="1900"
                            max="<?= (int) date("Y") + 1 ?>"
                            placeholder="<?= date("Y") ?>"
                            value="<?= htmlspecialchars($vehicle["year"]) ?>"
                        >

                    </div>


                    <div class="form-group">

                        <label for="plate_number">
                            Plate Number *
                        </label>

                        <input
                            type="text"
                            id="plate_number"
                            name="plate_number"
                            maxlength="30"
                            required
                            placeholder="e.g. ABC 1234"
                            value="<?= htmlspecialchars($vehicle["plate_number"]) ?>"
                        >

                    </div>


                </div>

            </div>


            <!-- =================================================
                 VEHICLE SPECIFICATIONS
            ================================================== -->

            <div class="form-section">

                <h3>
                    Vehicle Specifications
                </h3>


                <div class="form-grid">


                    <div class="form-group">

                        <label for="transmission">
                            Transmission *
                        </label>

                        <select
                            id="transmission"
                            name="transmission"
                            required
                        >

                            <option
                                value="Automatic"
                                <?= $vehicle["transmission"] === "Automatic" ? "selected" : "" ?>
                            >
                                Automatic
                            </option>

                            <option
                                value="Manual"
                                <?= $vehicle["transmission"] === "Manual" ? "selected" : "" ?>
                            >
                                Manual
                            </option>

                        </select>

                    </div>


                    <div class="form-group">

                        <label for="fuel_type">
                            Fuel Type *
                        </label>

                        <select
                            id="fuel_type"
                            name="fuel_type"
                            required
                        >

                            <?php $fuelTypes = ["Gasoline", "Diesel", "Hybrid", "Electric"]; ?>

                            <?php foreach ($fuelTypes as $fuel): ?>

                                <option
                                    value="<?= htmlspecialchars($fuel) ?>"
                                    <?= $vehicle["fuel_type"] === $fuel ? "selected" : "" ?>
                                >

                                    <?= htmlspecialchars($fuel) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>


                    <div class="form-group">

                        <label for="seats">
                            Number of Seats
                        </label>

                        <input
                            type="number"
                            id="seats"
                            name="seats"
                            min="1"
                            max="100"
                            placeholder="e.g. 5"
                            value="<?= htmlspecialchars($vehicle["seats"]) ?>"
                        >

                    </div>


                    <div class="form-group">

                        <label for="daily_rate">
                            Daily Rental Rate (₱) *
                        </label>

                        <input
                            type="number"
                            id="daily_rate"
                            name="daily_rate"
                            min="0"
                            step="0.01"
                            required
                            placeholder="e.g. 1800.00"
                            value="<?= htmlspecialchars($vehicle["daily_rate"]) ?>"
                        >

                    </div>


                    <div class="form-group">

                        <label for="status">
                            Vehicle Status *
                        </label>

                        <select
                            id="status"
                            name="status"
                            required
                        >

                            <?php foreach ($validStatuses as $vehicleStatus): ?>

                                <option
                                    value="<?= htmlspecialchars($vehicleStatus) ?>"
                                    <?= $vehicle["status"] === $vehicleStatus ? "selected" : "" ?>
                                >

                                    <?= htmlspecialchars($vehicleStatus) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>


                </div>

            </div>


            <!-- =================================================
                 DESCRIPTION
            ================================================== -->

            <div class="form-section">

                <h3>
                    Description
                </h3>


                <div class="form-grid">


                    <div class="form-group full">

                        <label for="description">
                            Vehicle Description
                        </label>

                        <textarea
                            id="description"
                            name="description"
                            maxlength="65535"
                            placeholder="Enter additional vehicle information..."
                        ><?= htmlspecialchars($vehicle["description"]) ?></textarea>

                    </div>


                </div>

            </div>


            <!-- =================================================
                 IMAGE
            ================================================== -->

            <div class="form-section">

                <h3>
                    Vehicle Image
                </h3>


                <div class="form-grid">


                    <div class="form-group full">

                        <label for="vehicle_image">
                            Primary Vehicle Image
                        </label>


                        <div class="file-upload">

                            <input
                                type="file"
                                id="vehicle_image"
                                name="vehicle_image"
                                accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                            >


                            <small>
                                JPG, PNG, or WEBP only. Maximum 5 MB.
                            </small>

                        </div>

                    </div>


                </div>

            </div>


            <!-- =================================================
                 ACTIONS
            ================================================== -->

            <div class="form-actions">

                <a
                    href="vehicles.php"
                    class="btn btn-secondary"
                >
                    Cancel
                </a>


                <button
                    type="submit"
                    class="btn btn-primary"
                >
                    Add Vehicle
                </button>

            </div>


        </form>

    </div>


</main>

