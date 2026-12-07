<?php
/** Controller-supplied view context (static analysis only).
 * @var mixed $categories
 * @var mixed $category
 * @var mixed $currentImage
 * @var mixed $error
 * @var mixed $errors
 * @var mixed $fuelOption
 * @var mixed $statusOption
 * @var mixed $transmissionOption
 * @var mixed $validFuelTypes
 * @var mixed $validStatuses
 * @var mixed $validTransmissions
 * @var mixed $vehicle
 * @var mixed $vehicleId
 */
?>
<main class="main">


    <!-- =================================================
         HEADER
    ================================================== -->

    <div class="page-header">


        <div>

            <h1>
                Edit Vehicle
            </h1>

            <p>
                Update vehicle information and fleet status.
            </p>

        </div>


        <div class="header-actions">


            <a
                href="vehicle-details.php?id=<?= (int) $vehicleId ?>"
                class="btn btn-secondary"
            >
                ← Cancel
            </a>


        </div>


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
         VEHICLE FORM
    ================================================== -->

    <form
        method="POST"
        enctype="multipart/form-data"
        autocomplete="off"
    >


        <input
            type="hidden"
            name="vehicle_id"
            value="<?= (int) $vehicleId ?>"
        >


        <!-- =================================================
             BASIC INFORMATION
        ================================================== -->

        <div class="form-card">


            <span class="vehicle-id">

                Vehicle #<?= (int) $vehicleId ?>

            </span>


            <h2>
                Basic Vehicle Information
            </h2>


            <div class="form-grid">


                <!-- CATEGORY -->

                <div class="form-group">

                    <label>

                        Category
                        <span>*</span>

                    </label>


                    <select
                        name="category_id"
                        required
                    >

                        <option value="">
                            Select Category
                        </option>


                        <?php foreach ($categories as $category): ?>


                            <option
                                value="<?= (int) $category["category_id"] ?>"
                                <?= (string) $vehicle["category_id"] ===
                                (string) $category["category_id"]
                                  ? "selected"
                                  : "" ?>
                            >

                                <?= htmlspecialchars($category["category_name"]) ?>

                            </option>


                        <?php endforeach; ?>


                    </select>

                </div>


                <!-- VEHICLE NAME -->

                <div class="form-group">

                    <label>

                        Vehicle Name
                        <span>*</span>

                    </label>


                    <input
                        type="text"
                        name="vehicle_name"
                        maxlength="100"
                        required
                        value="<?= htmlspecialchars($vehicle["vehicle_name"]) ?>"
                        placeholder="Example: Toyota Vios 2024"
                    >

                </div>


                <!-- PLATE NUMBER -->

                <div class="form-group">

                    <label>

                        Plate Number
                        <span>*</span>

                    </label>


                    <input
                        type="text"
                        name="plate_number"
                        maxlength="30"
                        required
                        value="<?= htmlspecialchars($vehicle["plate_number"]) ?>"
                        placeholder="Example: N01-1234"
                    >

                </div>


                <!-- BRAND -->

                <div class="form-group">

                    <label>
                        Brand
                    </label>


                    <input
                        type="text"
                        name="brand"
                        maxlength="50"
                        value="<?= htmlspecialchars($vehicle["brand"] ?? "") ?>"
                        placeholder="Example: Toyota"
                    >

                </div>


                <!-- MODEL -->

                <div class="form-group">

                    <label>
                        Model
                    </label>


                    <input
                        type="text"
                        name="model"
                        maxlength="50"
                        value="<?= htmlspecialchars($vehicle["model"] ?? "") ?>"
                        placeholder="Example: Vios"
                    >

                </div>


                <!-- YEAR -->

                <div class="form-group">

                    <label>
                        Year
                    </label>


                    <input
                        type="number"
                        name="year"
                        min="1900"
                        max="<?= (int) date("Y") + 1 ?>"
                        value="<?= htmlspecialchars($vehicle["year"] ?? "") ?>"
                        placeholder="Example: 2024"
                    >

                </div>


                <!-- TRANSMISSION -->

                <div class="form-group">

                    <label>

                        Transmission
                        <span>*</span>

                    </label>


                    <select
                        name="transmission"
                        required
                    >


                        <?php foreach ($validTransmissions as $transmissionOption): ?>


                            <option
                                value="<?= htmlspecialchars($transmissionOption) ?>"
                                <?= $vehicle["transmission"] === $transmissionOption
                                  ? "selected"
                                  : "" ?>
                            >

                                <?= htmlspecialchars($transmissionOption) ?>

                            </option>


                        <?php endforeach; ?>


                    </select>

                </div>


                <!-- FUEL TYPE -->

                <div class="form-group">

                    <label>

                        Fuel Type
                        <span>*</span>

                    </label>


                    <select
                        name="fuel_type"
                        required
                    >


                        <?php foreach ($validFuelTypes as $fuelOption): ?>


                            <option
                                value="<?= htmlspecialchars($fuelOption) ?>"
                                <?= $vehicle["fuel_type"] === $fuelOption ? "selected" : "" ?>
                            >

                                <?= htmlspecialchars($fuelOption) ?>

                            </option>


                        <?php endforeach; ?>


                    </select>

                </div>


                <!-- SEATS -->

                <div class="form-group">

                    <label>
                        Number of Seats
                    </label>


                    <input
                        type="number"
                        name="seats"
                        min="1"
                        max="100"
                        value="<?= htmlspecialchars($vehicle["seats"] ?? "") ?>"
                        placeholder="Example: 5"
                    >

                </div>


                <!-- DAILY RATE -->

                <div class="form-group">

                    <label>

                        Daily Rental Rate
                        <span>*</span>

                    </label>


                    <input
                        type="number"
                        name="daily_rate"
                        min="0"
                        step="0.01"
                        required
                        value="<?= htmlspecialchars($vehicle["daily_rate"]) ?>"
                        placeholder="Example: 1800.00"
                    >

                    <div class="help-text">

                        Amount charged per rental day.

                    </div>

                </div>


                <!-- STATUS -->

                <div class="form-group">

                    <label>

                        Vehicle Status
                        <span>*</span>

                    </label>


                    <select
                        name="status"
                        required
                    >


                        <?php foreach ($validStatuses as $statusOption): ?>


                            <option
                                value="<?= htmlspecialchars($statusOption) ?>"
                                <?= $vehicle["status"] === $statusOption ? "selected" : "" ?>
                            >

                                <?= htmlspecialchars($statusOption) ?>

                            </option>


                        <?php endforeach; ?>


                    </select>


                    <div class="help-text">

                        Available = ready for rental.
                        Rented = currently rented.
                        Maintenance = undergoing maintenance.
                        Unavailable = temporarily unavailable.

                    </div>

                </div>


                <!-- DESCRIPTION -->

                <div class="form-group full">

                    <label>
                        Description
                    </label>


                    <textarea
                        name="description"
                        placeholder="Enter vehicle description..."
                    ><?= htmlspecialchars($vehicle["description"] ?? "") ?></textarea>


                </div>


            </div>


        </div>


        <!-- =================================================
             VEHICLE IMAGE
        ================================================== -->

        <div class="form-card">


            <h2>
                Vehicle Image
            </h2>


            <div class="image-section">


                <!-- CURRENT IMAGE -->

                <div>


                    <label
                        style="
                            display:block;
                            font-size:13px;
                            font-weight:600;
                            margin-bottom:8px;
                        "
                    >
                        Current Image
                    </label>


                    <div class="current-image">


                        <?php if ($currentImage !== ""): ?>


                            <img
                                src="<?= htmlspecialchars($currentImage) ?>"
                                alt="<?= htmlspecialchars($vehicle["vehicle_name"]) ?>"
                                onerror="showCurrentImageError(this)"
                            >


                            <div
                                class="no-image"
                                style="display:none;"
                            >

                                <div class="no-image-icon">
                                    <span class="de-icon de-icon-car" aria-hidden="true"></span>
                                </div>

                                Image unavailable.

                            </div>


                        <?php else: ?>


                            <div class="no-image">

                                <div class="no-image-icon">
                                    <span class="de-icon de-icon-car" aria-hidden="true"></span>
                                </div>

                                No image available.

                            </div>


                        <?php endif; ?>


                    </div>


                </div>


                <!-- UPLOAD NEW IMAGE -->

                <div class="form-group">


                    <label>
                        Replace Vehicle Image
                    </label>


                    <input
                        type="file"
                        name="vehicle_image"
                        id="vehicle_image"
                        class="file-input"
                        accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                    >


                    <div class="help-text">

                        Optional. Leave empty to keep the current image.

                        <br>

                        Maximum file size: 5 MB.

                        <br>

                        Allowed formats: JPG, PNG, WEBP.

                    </div>


                    <div
                        class="image-preview"
                        id="imagePreview"
                    >

                        <img
                            id="previewImage"
                            src=""
                            alt="New Vehicle Image Preview"
                        >

                    </div>


                </div>


            </div>


        </div>


        <!-- =================================================
             ACTIONS
        ================================================== -->

        <div class="form-card">


            <div class="form-actions">


                <a
                    href="vehicle-details.php?id=<?= (int) $vehicleId ?>"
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


        </div>


    </form>


</main>

<script>

/*
|--------------------------------------------------------------------------
| IMAGE PREVIEW
|--------------------------------------------------------------------------
*/

const imageInput =
    document.getElementById(
        "vehicle_image"
    );


const imagePreview =
    document.getElementById(
        "imagePreview"
    );


const previewImage =
    document.getElementById(
        "previewImage"
    );


if (imageInput) {

    imageInput.addEventListener(
        "change",
        function()
        {

            const file =
                this.files[0];


            if (!file) {

                imagePreview.style.display =
                    "none";

                previewImage.src =
                    "";

                return;

            }


            /*
            |--------------------------------------------------------------------------
            | FILE SIZE
            |--------------------------------------------------------------------------
            */

            const maxSize =
                5 * 1024 * 1024;


            if (
                file.size > maxSize
            ) {

                alert(
                    "The selected image is larger than 5 MB."
                );

                this.value = "";

                imagePreview.style.display =
                    "none";

                return;

            }


            /*
            |--------------------------------------------------------------------------
            | PREVIEW
            |--------------------------------------------------------------------------
            */

            const reader =
                new FileReader();


            reader.onload =
                function(event)
                {

                    previewImage.src =
                        event.target.result;

                    imagePreview.style.display =
                        "block";

                };


            reader.readAsDataURL(file);

        }
    );

}


/*
|--------------------------------------------------------------------------
| CURRENT IMAGE ERROR
|--------------------------------------------------------------------------
*/

function showCurrentImageError(image)
{

    image.style.display =
        "none";


    const fallback =
        image.nextElementSibling;


    if (fallback) {

        fallback.style.display =
            "block";

    }

}

</script>

