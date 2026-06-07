<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Updates public/import-templates/import-requirements-matrix.xlsx:
 * - Ensures each sheet has a "Notes" column.
 * - Fills Notes for known columns (imports/templates guidance).
 *
 * Run:
 *   php scripts/update_import_requirements_matrix.php
 */
$path = $argv[1] ?? (__DIR__.'/../public/import-templates/import-requirements-matrix.xlsx');

if (! file_exists($path)) {
    fwrite(STDERR, "File not found: {$path}\n");
    exit(1);
}

// Notes mapping by sheet title → column name (as written in the matrix) → note text.
$notesBySheet = [
    // Admins import
    'admins' => [
        'name' => 'Required. String 6–256 (letters/spaces).',
        'username' => 'Optional. String 6–256. Must be unique if provided.',
        'email' => 'Required. Valid email. Must be unique.',
        'phone' => 'Required. Must be international format +{10..15 digits}. Must be unique.',
        'birth_date' => 'Optional. Date (YYYY-MM-DD) or Excel date. Must be before today.',
        'password' => 'Optional. If empty, default password is used. If provided: 8–256 chars.',
        'status' => 'Required. 0 or 1.',
        'blocked' => 'Required. 0 or 1.',
        'role_id' => 'Required. Integer. Must exist in roles table.',
    ],

    // Drivers import
    'drivers' => [
        'name' => 'Required. String 3–100. Letters/spaces only.',
        'username' => 'Optional. Unique if provided.',
        'email' => 'Required. Valid email. Unique.',
        'phone' => 'Required. International +{10..15 digits}. Unique.',
        'password' => 'Optional. If provided must meet complexity (upper/lower/digit/symbol).',
        'status' => 'Required. Integer enum (DriverStatus).',
        'blocked' => 'Required. 0 or 1.',
        'preferable_language' => 'Optional. Language key like en/ar.',
        'gender' => 'Not used by current importer (ignored).',
        'bio' => 'Optional. String 50–500.',
        'address' => 'Optional. String 20–500.',
        'address_latitude' => 'Optional. Decimal between -90 and 90.',
        'address_longitude' => 'Optional. Decimal between -180 and 180.',
        'parking_address' => 'Required. String 5–255.',
        'parking_latitude' => 'Required. Decimal between -90 and 90.',
        'parking_longitude' => 'Required. Decimal between -180 and 180.',
        'nationality' => 'Required. Integer country id (exists:countries,id).',
        'national_id' => 'Required. National ID string (see Driver import rules).',
        'birthday' => 'Required. Date (YYYY-MM-DD) or Excel date.',
        'emergency_contact' => 'Required. String.',
        'alternate_number' => 'Optional. Phone string.',
        'home_area' => 'Optional. Integer (area id).',
        'license_number' => 'Required. String.',
        'issue_date' => 'Required. Date (YYYY-MM-DD) or Excel date.',
        'expiry_date' => 'Required. Date (YYYY-MM-DD) or Excel date (after issue_date).',
        'class' => 'Required. Comma-separated or JSON array of integers (DriverLicenseClass, values 1-16).',
        'plate_type' => 'Required. Comma-separated or JSON array of integers (DriverLicensePlateType allowed vehicles, values 1-5).',
        'authority' => 'Optional. String.',
    ],

    // Tenants import
    'tenants' => [
        // This sheet uses human labels in column A (not raw column keys).
        'Name (EN)' => 'Required. Tenant name in English (name_en).',
        'Name (AR)' => 'Required when supported. Tenant name in Arabic (name_ar).',
        'Code' => 'Optional. Unique. If empty, generated from name.',
        'Type' => 'Required. Integer enum (TenantTypeEnum) or mapped string (corporate/school).',
        'Status' => 'Required. 0 or 1.',
        'Phone' => 'Required. International +{10..15 digits}. Unique.',
        'Email' => 'Optional. Valid email. Unique if provided.',
    ],

    // Tenant admins (admin-side template)
    'tenant-admins' => [
        'tenant_id' => 'Required (admin import). Integer tenant id.',
        'role_id' => 'Required. Integer. Must exist in tenant_roles table.',
        'name' => 'Required. String 3–256.',
        'username' => 'Optional. Unique if provided.',
        'email' => 'Required. Valid email. Unique.',
        'phone' => 'Required. International +{10..15 digits}. Unique.',
        'birth_date' => 'Optional. Date (YYYY-MM-DD) or Excel date. Must be before today.',
        'password' => 'Optional. 8–256. If empty, default password is used.',
        'status' => 'Required. 0 or 1.',
        'blocked' => 'Required. 0 or 1.',
    ],

    // Users import
    'users' => [
        'name' => 'Required. String 6–256.',
        'tenant_id' => 'Integer. Tenant ID. Required when importing via admin template; determines which tenant the user belongs to.',
        'tenant_contract_id' => 'Integer. Required. Must exist in tenant_contracts and belong to the same tenant_id.',
        'email' => 'Required. Valid email. Must be unique.',
        'username' => 'Optional/nullable. If provided must be unique; if empty import may fallback to email prefix.',
        'phone' => 'Required. Must be international format like +9665XXXXXXXX (10–15 digits) and unique.',
        'type' => 'Required. Integer enum (UserTypeEnum).',
        'address' => 'Required. String up to 1000 chars.',
        'address_latitude' => 'Required. Decimal between -90 and 90.',
        'address_longitude' => 'Required. Decimal between -180 and 180.',
        'status' => '0 or 1. 1 = active.',
        'blocked' => '0 or 1. 1 = blocked.',
        'allowed_to_send_special_trip_requests' => '0 or 1.',
        'allowed_to_send_dynamic_trip_requests' => '0 or 1.',
        'preferable_language' => 'Optional. Language key like en or ar.',
        'password' => 'Optional. If empty, importer may set a default password; if provided it will be hashed.',
    ],

    // Vehicles import
    'vehicles' => [
        'vehicle_brand_id' => 'Required. Integer. Must exist in vehicle_brands.',
        'vehicle_model_id' => 'Required. Integer. Must exist in vehicle_models.',
        'vehicle_model_type_id' => 'Required. Integer. Must exist in vehicle_model_types.',
        'country_id' => 'Required. Integer. Must exist in countries.',
        'year' => 'Required. Integer between 1990 and next year.',
        'capacity' => 'Required. Integer ≥ 1.',
        'driver_id' => 'Optional. Integer driver id. If set but driver not found, importer will set it to NULL.',
        'status' => 'Required. Integer enum (VehicleStatusEnum).',
        'is_owned' => 'Optional. Integer 0 or 1. 1 = company-owned (default). 0 = not company-owned.',
        'gearbox' => 'Required. Integer enum (GearBoxEnum).',
        'fuel_type' => 'Required. Integer enum (FuelTypeEnum).',
        'body_type' => 'Required. Integer enum (VehicleBodyTypeEnum).',
        'current_mileage' => 'Required. Integer ≥ 0.',
        'plate_number' => 'Required. Unique plate number string.',
        'insurance_expiry' => 'Required. Date (YYYY-MM-DD) or Excel date.',
        'registration_expiry' => 'Required. Date (YYYY-MM-DD) or Excel date.',
        'special_options' => 'Optional. CSV like \"1,2\" or JSON array like [1,2]. Each id must exist in special_options.',
    ],

    // Vehicle catalog imports (brands/models/types)
    'vehicle-brands' => [
        'brand_title_en' => 'Brand title in English (required if importing brand).',
        'brand_title_ar' => 'Brand title in Arabic (optional; filled from English if omitted).',
        'country_id' => 'Optional. Integer. Must exist in countries.',
        'status' => 'Required. 0 or 1.',
        'order' => 'Optional. Integer ≥ 0.',
        'brand_id' => 'Optional. Existing brand id to update by id (advanced).',
    ],
    'vehicle-models' => [
        'brand_id' => 'Required when importing model titles. Integer vehicle brand id.',
        'model_title_en' => 'Model title in English (required if importing model).',
        'model_title_ar' => 'Model title in Arabic (optional; filled from English if omitted).',
        'status' => 'Required. 0 or 1.',
        'order' => 'Optional. Integer ≥ 0.',
        'brand_model_id' => 'Optional. Existing vehicle model id to update by id.',
    ],
    'vehicle-model-types' => [
        'brand_id' => 'Required or inferable when importing model type. Integer vehicle brand id.',
        'brand_model_id' => 'Required when importing model type titles. Integer vehicle model id.',
        'model_type_en' => 'Model type title in English (required if importing type).',
        'model_type_ar' => 'Model type title in Arabic (optional; filled from English if omitted).',
        'status' => 'Required. 0 or 1.',
        'order' => 'Optional. Integer ≥ 0.',
    ],

    // Maintenance imports
    'service-centers' => [
        'title_en' => 'Required (or title/title_ar). At least one title column must be present.',
        'title_ar' => 'Optional.',
        'title' => 'Legacy fallback title (used to fill locales).',
        'is_periodic' => 'Required. 0 or 1. At least one of is_periodic/is_critical must be 1.',
        'is_critical' => 'Required. 0 or 1. At least one of is_periodic/is_critical must be 1.',
        'status' => 'Required. 0 or 1.',
        'state_id' => 'Required. Integer. exists:states,id.',
        'city_id' => 'Required. Integer. exists:cities,id.',
        'address' => 'Required. String 5–255.',
        'latitude' => 'Required. Decimal between -90 and 90.',
        'longitude' => 'Required. Decimal between -180 and 180.',
    ],
    'gas-stations' => [
        'title_en' => 'Required (or title/title_ar). At least one title column must be present.',
        'title_ar' => 'Optional.',
        'title' => 'Legacy fallback title (used to fill locales).',
        'fuel_brand_id' => 'Required. Integer. exists:fuel_brands,id.',
        'is_petrol' => 'Required. 0 or 1. At least one of is_petrol/is_gas must be 1.',
        'is_gas' => 'Required. 0 or 1. At least one of is_petrol/is_gas must be 1.',
        'status' => 'Required. 0 or 1.',
        'state_id' => 'Required. Integer. exists:states,id.',
        'city_id' => 'Required. Integer. exists:cities,id.',
        'address' => 'Required. String 5–255.',
        'latitude' => 'Required. Decimal between -90 and 90.',
        'longitude' => 'Required. Decimal between -180 and 180.',
    ],
    'fuel-brands' => [
        'title_en' => 'Required (or title/title_ar). At least one title column must be present.',
        'title_ar' => 'Optional.',
        'title' => 'Legacy fallback title.',
        'description_en' => 'Optional (or description/description_ar).',
        'description_ar' => 'Optional.',
        'description' => 'Legacy fallback description.',
        'status' => 'Required. 0 or 1.',
    ],
    'car-washes' => [
        'title_en' => 'Required (or title/title_ar).',
        'title_ar' => 'Optional.',
        'title' => 'Legacy fallback title.',
        'status' => 'Required. 0 or 1.',
        'state_id' => 'Required. Integer. exists:states,id.',
        'city_id' => 'Required. Integer. exists:cities,id.',
        'address' => 'Required. String 5–255.',
        'latitude' => 'Required. Decimal between -90 and 90.',
        'longitude' => 'Required. Decimal between -180 and 180.',
    ],
    'offices' => [
        'title_en' => 'Required (or title/title_ar).',
        'title_ar' => 'Optional.',
        'title' => 'Legacy fallback title.',
        'status' => 'Required. 0 or 1.',
        'state_id' => 'Required. Integer. exists:states,id.',
        'city_id' => 'Required. Integer. exists:cities,id.',
        'address' => 'Required. String 5–255.',
        'latitude' => 'Required. Decimal between -90 and 90.',
        'longitude' => 'Required. Decimal between -180 and 180.',
    ],

    // Tenant routes import
    'tenant-routes' => [
        'code' => 'Optional. Unique route code. If empty, code will be generated from name.',
        'codename' => 'Optional legacy alias for code (if present in older sheets).',
        'tenant_id' => 'Required. Integer tenant id.',
        'tenant_contract_id' => 'Required. Integer. Must exist in tenant_contracts for the given tenant_id.',
        'tenant_branch_id' => 'Required. Integer. Must exist and belong to tenant_id.',
        'type' => 'Required. Integer enum (TenantRouteTypeEnum).',
        'status' => 'Required. 0 or 1.',
        'vehicle_model_id' => 'Required. Integer. Must exist in vehicle_models.',
        'vehicle_year_from' => 'Required. Integer ≥ 1900.',
        'vehicle_year_to' => 'Required. Integer ≥ vehicle_year_from.',
        'name_en' => 'Required. English name.',
        'name_ar' => 'Required. Arabic name (can be same as English if needed).',
        'description_en' => 'Optional.',
        'description_ar' => 'Optional.',
        'name' => 'Legacy fallback: used if name_en is empty.',
    ],

    // Route shifts import (combined workbook)
    'route-shifts' => [
        'shift_code' => 'Required. Import key; also becomes route_shifts.code unless explicit code column is provided. Must match shift_code in route-shift-stops.',
        'shift_name' => 'Legacy fallback identifier; use only if shift_code is missing (older templates).',
        'tenant_id' => 'Required. Integer tenant id.',
        'tenant_contract_id' => 'Required. Integer. Must exist in tenant_contracts for tenant_id.',
        'route_id' => 'Required. Tenant route id (tenant_routes.id) for the same tenant.',
        'tenant_route_id' => 'Legacy alias for route_id.',
        'code' => 'Optional. Explicit code to store in route_shifts.code; if empty, shift_code is used.',
        'direction' => 'Required. Integer enum (RouteShiftDirectionEnum).',
        'status' => 'Required. 0 or 1.',
        'max_capacity' => 'Required. Integer ≥ 1. Must not exceed selected vehicle capacity.',
        'schedule_type' => 'Required. Integer enum (RouteShiftScheduleEnum).',
        'start_date' => 'Required. YYYY-MM-DD. Maps to effective_from.',
        'end_date' => 'Required. YYYY-MM-DD. Maps to effective_until (must be ≥ start_date).',
        'days_of_week' => 'Required. Comma-separated. Accepts 1–7 or day names (Sunday, Monday, …).',
        'start_time' => 'Required. Time (HH:mm or HH:mm:ss). Maps to scheduled_start_time.',
        'arrival_time' => 'Required. Time (HH:mm or HH:mm:ss). Maps to scheduled_arrival_time.',
        'work_start_time' => 'Optional. Time (HH:mm or HH:mm:ss).',
        'work_end_time' => 'Optional. Time (HH:mm or HH:mm:ss).',
        'driver_id' => 'Required. Integer. Driver id. Maps to default_driver_id.',
        'vehicle_id' => 'Required. Integer. Vehicle id. Maps to default_vehicle_id.',
        'name_en' => 'Required.',
        'name_ar' => 'Required.',
        'description_en' => 'Optional.',
        'description_ar' => 'Optional.',
    ],
    'route-shift-stops' => [
        'shift_code' => 'Required. Must match a shift_code from route-shifts sheet.',
        'order' => 'Required. Integer ≥ 1. Stop order within the shift.',
        'latitude' => 'Required. Decimal between -90 and 90.',
        'longitude' => 'Required. Decimal between -180 and 180.',
        'arrival_time' => 'Optional. Time for scheduled_arrival_time (HH:mm or HH:mm:ss).',
        'name_en' => 'Required.',
        'address_en' => 'Optional.',
        'name_ar' => 'Optional (falls back to English if empty).',
        'address_ar' => 'Optional (falls back to English if empty).',
    ],

    // Trips import
    'trips' => [
        'trip_name' => 'Required. String key linking trips sheet rows to trip-stops sheet rows. Must be unique in the file.',
        'tenant_id' => 'Required. Integer tenant id.',
        'tenant_contract_id' => 'Optional. Integer. If set, must exist in tenant_contracts for tenant_id.',
        'tenant_route_id' => 'Required. Integer tenant route id.',
        'route_shift_id' => 'Required. Integer route shift id.',
        'tenant_branch_id' => 'Required. Integer tenant branch id.',
        'type' => 'Required. Integer enum (TripTypeEnum).',
        'direction' => 'Required. Integer enum (TripDirectionEnum).',
        'trip_date' => 'Required. YYYY-MM-DD (today or future).',
        'scheduled_start_time' => 'Required. Time (HH:mm:ss) or datetime. Combined with trip_date on import.',
        'scheduled_end_time' => 'Required. Time (HH:mm:ss) or datetime. Must be after scheduled_start_time.',
        'driver_id' => 'Required. Integer driver id.',
        'vehicle_id' => 'Required. Integer vehicle id.',
        'max_capacity' => 'Required. Integer ≥ 1.',
        'copy_passengers_from_shift' => 'Required. 0 or 1. If 1, passengers are copied from the route shift.',
        'notes' => 'Optional. String.',
    ],
    'trip-stops' => [
        'trip_name' => 'Required. Must match a trip_name in the trips sheet. Each trip must have at least 2 stops.',
        'stop_order' => 'Required. Integer ≥ 1.',
        'stop_latitude' => 'Required. Decimal between -90 and 90.',
        'stop_longitude' => 'Required. Decimal between -180 and 180.',
        'stop_scheduled_arrival_time' => 'Required. Time (HH:mm:ss). Combined with trip_date from the trips sheet.',
        'stop_name_en' => 'Required.',
        'stop_address_en' => 'Optional.',
    ],

    // Trip requests import (admin)
    'special-trip-requests' => [
        'tenant_id' => 'Required. Integer tenant id.',
        'tenant_contract_id' => 'Required. Integer. Must exist in tenant_contracts for tenant_id.',
        'user_id' => 'Required. Integer user id.',
        'driver_id' => 'Required. Integer driver id.',
        'vehicle_id' => 'Required. Integer vehicle id.',
        'pickup_latitude' => 'Required. Decimal between -90 and 90.',
        'pickup_longitude' => 'Required. Decimal between -180 and 180.',
        'pickup_address' => 'Optional. String.',
        'destination_latitude' => 'Required. Decimal between -90 and 90.',
        'destination_longitude' => 'Required. Decimal between -180 and 180.',
        'destination_address' => 'Optional. String.',
        'requested_trip_date' => 'Required. YYYY-MM-DD.',
        'requested_start_time' => 'Required. Time (HH:mm[:ss]) or datetime. Combined with requested_trip_date on import.',
        'body_type' => 'Required. Integer enum (VehicleBodyTypeEnum).',
        'charge_code' => 'Optional.',
        'fm_number' => 'Optional.',
        'notes' => 'Optional.',
    ],
    'dynamic-trip-requests' => [
        'tenant_id' => 'Required. Integer tenant id.',
        'tenant_contract_id' => 'Required. Integer. Must exist in tenant_contracts for tenant_id.',
        'user_id' => 'Required. Integer user id.',
        'driver_id' => 'Required. Integer driver id.',
        'vehicle_id' => 'Required. Integer vehicle id.',
        'pickup_latitude' => 'Required. Decimal between -90 and 90.',
        'pickup_longitude' => 'Required. Decimal between -180 and 180.',
        'pickup_address' => 'Optional. String.',
        'destination_latitude' => 'Required. Decimal between -90 and 90.',
        'destination_longitude' => 'Required. Decimal between -180 and 180.',
        'destination_address' => 'Optional. String.',
        'requested_trip_date' => 'Required. YYYY-MM-DD.',
        'requested_start_time' => 'Required. Time (HH:mm[:ss]) or datetime. Combined with requested_trip_date on import.',
        'body_type' => 'Required. Integer enum (VehicleBodyTypeEnum).',
        'charge_code' => 'Optional.',
        'fm_number' => 'Optional.',
        'notes' => 'Optional.',
    ],

    // Tenant-side templates (public/import-templates/tenant/*.xlsx)
    'riders' => [
        'tenant_id' => 'Required. Integer tenant id.',
        'tenant_contract_id' => 'Required. Integer. Must exist in tenant_contracts for tenant_id.',
        'name' => 'Required.',
        'email' => 'Required. Valid email. Must be unique.',
        'phone' => 'Required. Must be international format like +9665XXXXXXXX (10–15 digits) and unique.',
        'username' => 'Optional/nullable. If provided must be unique; if empty may fallback to email prefix.',
        'type' => 'Required. Integer enum (UserTypeEnum).',
        'status' => '0 or 1. 1 = active.',
        'blocked' => '0 or 1. 1 = blocked.',
        'allowed_to_send_special_trip_requests' => '0 or 1.',
        'allowed_to_send_dynamic_trip_requests' => '0 or 1.',
        'address' => 'Required.',
        'address_latitude' => 'Required. Decimal between -90 and 90.',
        'address_longitude' => 'Required. Decimal between -180 and 180.',
        'preferable_language' => 'Optional. Language key like en or ar.',
        'password' => 'Optional.',
    ],
    'tenant-admins' => [
        'tenant_id' => 'Required. Integer tenant id.',
        'tenant_contract_id' => 'Required. Integer. Must exist in tenant_contracts for tenant_id.',
        'role_id' => 'Required. Integer role id.',
        'name' => 'Required.',
        'email' => 'Required. Valid email. Must be unique.',
        'phone' => 'Required. Must be international format like +9665XXXXXXXX (10–15 digits) and unique.',
        'status' => '0 or 1.',
        'blocked' => '0 or 1.',
        'username' => 'Optional. Unique if provided.',
        'birth_date' => 'Optional. Date (YYYY-MM-DD) or Excel date. Must be before today.',
        'password' => 'Optional. If empty, default password is used.',
    ],
    // Tenant special/dynamic trip requests matrices typically omit tenant_id; tenant is implied by authenticated tenant admin.
    'special-trip-requests (tenant)' => [
        'tenant_contract_id' => 'Required. Integer. Must exist in tenant_contracts for the current tenant.',
        'user_id' => 'Required. Integer user id.',
        'pickup_latitude' => 'Required. Decimal between -90 and 90.',
        'pickup_longitude' => 'Required. Decimal between -180 and 180.',
        'pickup_address' => 'Optional.',
        'destination_latitude' => 'Required. Decimal between -90 and 90.',
        'destination_longitude' => 'Required. Decimal between -180 and 180.',
        'destination_address' => 'Optional.',
        'requested_trip_date' => 'Required. YYYY-MM-DD.',
        'requested_start_time' => 'Required. Time (HH:mm[:ss]) or datetime.',
        'body_type' => 'Required. Integer enum (VehicleBodyTypeEnum).',
        'charge_code' => 'Optional.',
        'fm_number' => 'Optional.',
        'notes' => 'Optional.',
    ],
    'dynamic-trip-requests (tenant)' => [
        'tenant_contract_id' => 'Required. Integer. Must exist in tenant_contracts for the current tenant.',
        'user_id' => 'Required. Integer user id.',
        'pickup_latitude' => 'Required. Decimal between -90 and 90.',
        'pickup_longitude' => 'Required. Decimal between -180 and 180.',
        'pickup_address' => 'Optional.',
        'destination_latitude' => 'Required. Decimal between -90 and 90.',
        'destination_longitude' => 'Required. Decimal between -180 and 180.',
        'destination_address' => 'Optional.',
        'requested_trip_date' => 'Required. YYYY-MM-DD.',
        'requested_start_time' => 'Required. Time (HH:mm[:ss]) or datetime.',
        'body_type' => 'Required. Integer enum (VehicleBodyTypeEnum).',
        'charge_code' => 'Optional.',
        'fm_number' => 'Optional.',
        'notes' => 'Optional.',
    ],

    // Admin requirements matrix also includes tenant-prefixed sheets
    'tenant-riders' => [
        'name' => 'Required. String 6–256.',
        'username' => 'Optional/nullable. Unique if provided; if empty may fallback to email prefix.',
        'email' => 'Required. Valid email. Unique.',
        'phone' => 'Required. International +{10..15 digits}. Unique.',
        'tenant_id' => 'May be implied in tenant portal; if present must be integer tenant id.',
        'tenant_contract_id' => 'Required. Integer. Must exist in tenant_contracts for the tenant.',
        'type' => 'Required. Integer enum (UserTypeEnum).',
        'address' => 'Required. String up to 1000 chars.',
        'address_latitude' => 'Required. Decimal between -90 and 90.',
        'address_longitude' => 'Required. Decimal between -180 and 180.',
        'status' => '0 or 1.',
        'blocked' => '0 or 1.',
        'allowed_to_send_special_trip_requests' => '0 or 1.',
        'allowed_to_send_dynamic_trip_requests' => '0 or 1.',
        'password' => 'Optional.',
        'preferable_language' => 'Optional. Language key like en/ar.',
    ],
    'tenant-tenant-admins' => [
        'role_id' => 'Required. Integer. Must exist in tenant_roles table.',
        'name' => 'Required. String 3–256.',
        'username' => 'Optional. Unique if provided.',
        'email' => 'Required. Valid email. Unique.',
        'phone' => 'Required. International +{10..15 digits}. Unique.',
        'birth_date' => 'Optional. Date (YYYY-MM-DD) or Excel date. Must be before today.',
        'status' => 'Required. 0 or 1.',
        'blocked' => 'Required. 0 or 1.',
        'password' => 'Optional. If empty, default password is used.',
    ],
    'tenant-special-trip-requests' => [
        'notes' => 'Optional.',
        'user_id' => 'Required. Integer user id.',
        'pickup_latitude' => 'Required. Decimal between -90 and 90.',
        'pickup_longitude' => 'Required. Decimal between -180 and 180.',
        'pickup_address' => 'Optional.',
        'destination_latitude' => 'Required. Decimal between -90 and 90.',
        'destination_longitude' => 'Required. Decimal between -180 and 180.',
        'destination_address' => 'Optional.',
        'requested_trip_date' => 'Required. YYYY-MM-DD.',
        'requested_start_time' => 'Required. Time (HH:mm[:ss]) or datetime.',
        'body_type' => 'Required. Integer enum (VehicleBodyTypeEnum).',
        'charge_code' => 'Optional.',
        'fm_number' => 'Optional.',
        'tenant_contract_id' => 'Required. Integer. Must exist in tenant_contracts for the tenant.',
    ],
    'tenant-dynamic-trip-requests' => [
        'notes' => 'Optional.',
        'user_id' => 'Required. Integer user id.',
        'pickup_latitude' => 'Required. Decimal between -90 and 90.',
        'pickup_longitude' => 'Required. Decimal between -180 and 180.',
        'pickup_address' => 'Optional.',
        'destination_latitude' => 'Required. Decimal between -90 and 90.',
        'destination_longitude' => 'Required. Decimal between -180 and 180.',
        'destination_address' => 'Optional.',
        'requested_trip_date' => 'Required. YYYY-MM-DD.',
        'requested_start_time' => 'Required. Time (HH:mm[:ss]) or datetime.',
        'body_type' => 'Required. Integer enum (VehicleBodyTypeEnum).',
        'charge_code' => 'Optional.',
        'fm_number' => 'Optional.',
        'tenant_contract_id' => 'Required. Integer. Must exist in tenant_contracts for the tenant.',
    ],
];

$spreadsheet = IOFactory::load($path);

foreach ($spreadsheet->getWorksheetIterator() as $sheet) {
    $title = $sheet->getTitle();

    $highestCol = $sheet->getHighestColumn(1);
    $highestColIndex = Coordinate::columnIndexFromString($highestCol);

    // Read header row into array and normalize.
    $headerValues = [];
    for ($c = 1; $c <= $highestColIndex; $c++) {
        $headerValues[$c] = trim((string) $sheet->getCell([$c, 1])->getValue());
    }

    $notesColIndex = null;
    foreach ($headerValues as $idx => $val) {
        if (strtolower($val) === 'notes') {
            $notesColIndex = $idx;
            break;
        }
    }

    if ($notesColIndex === null) {
        // Add Notes as the next column.
        $notesColIndex = $highestColIndex + 1;
        $sheet->setCellValue([$notesColIndex, 1], 'Notes');
    }

    $maxRow = $sheet->getHighestDataRow();
    $notesMap = $notesBySheet[$title] ?? [];
    if (in_array($title, ['special-trip-requests', 'dynamic-trip-requests'], true) && str_contains($path, DIRECTORY_SEPARATOR.'tenant'.DIRECTORY_SEPARATOR)) {
        $notesMap = $notesBySheet[$title.' (tenant)'] ?? $notesMap;
    }

    // Ensure newly required columns exist in the matrix even if older versions were missing them.
    if ($title === 'users') {
        $found = false;
        for ($r = 2; $r <= $maxRow; $r++) {
            if (trim((string) $sheet->getCell([1, $r])->getValue()) === 'tenant_contract_id') {
                $found = true;
                break;
            }
        }
        if (! $found) {
            $maxRow++;
            $sheet->setCellValue([1, $maxRow], 'tenant_contract_id');
            $sheet->setCellValue([2, $maxRow], 'required');
        }
    }

    // Most sheets use "column" in A and "required_or_not_required" in B.
    // Some use "Column" / "Required" already — we always read the column name from column A.
    for ($r = 2; $r <= $maxRow; $r++) {
        $columnName = trim((string) $sheet->getCell([1, $r])->getValue());
        if ($columnName === '') {
            continue;
        }

        $note = $notesMap[$columnName] ?? null;
        if (is_string($note) && $note !== '') {
            $sheet->setCellValue([$notesColIndex, $r], $note);
        }
    }
}

$writer = IOFactory::createWriter($spreadsheet, 'Xlsx');

try {
    $writer->save($path);
    echo "Updated: {$path}\n";
} catch (\Throwable $e) {
    $fallbackPath = preg_replace('/\.xlsx$/i', '', $path).'-updated.xlsx';
    $writer->save($fallbackPath);
    echo "Could not overwrite (file may be open). Wrote: {$fallbackPath}\n";
}
