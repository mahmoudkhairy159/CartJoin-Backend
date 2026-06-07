<?php

return [
    'image' => [
        'max_dimensions' => 'Photo must not exceed 150x150 pixels.',
    ],
    'phone' => [
        'required' => 'Phone number is required.',
        'format' => 'Invalid phone number format. Example: +20 1127 873 310.',
        'length' => 'Phone number must be 10–15 digits.',
        'unique' => 'The phone number has already been taken.',
        'deleted' => 'This phone number is associated with a deleted account. Please use a different phone number or contact support to restore your account.',
    ],
    'bio' => [
        'min' => 'Bio must be at least 50 characters.',
        'max' => 'Bio cannot exceed 500 characters.',
    ],
    'address' => [
        'min' => 'Address must be at least 50 characters.',
        'max' => 'Address cannot exceed 500 characters.',
    ],
    'birthday' => [
        'required' => 'Birthday is required.',
        'format' => 'Invalid date format. Use DD/MM/YYYY.',
        'invalid' => 'Invalid date format. Use DD/MM/YYYY.',
        'min_age' => 'Driver must be at least 18 years old.',
    ],
    'license_image' => [
        'required' => 'License image is required.',
        'invalid' => 'Invalid license image format. Only JPEG or PNG allowed.',
        'max_size' => 'License image must not exceed 2MB.',
        'dimensions' => 'License image must be exactly 150x150 pixels.',
    ],
    'issue_date' => [
        'required' => 'Issue date is required.',
        'format' => 'Invalid issue date format.',
        'invalid' => 'Invalid issue date format.',
        'future' => 'Issue date cannot be in the future.',
    ],
    'expiry_date' => [
        'required' => 'Expiry date is required.',
        'format' => 'Invalid expiry date format.',
        'invalid' => 'Invalid expiry date format.',
        'past' => 'Expiry date must be in the future.',
        'before_issue' => 'Expiry date must be later than issue date.',
    ],
    'password' => [
        'required' => 'Password is required.',
        'complexity' => 'Password must include uppercase, lowercase, number, and special character.',
    ],
    'email' => [
        'deleted' => 'This email is associated with a deleted account. Please use a different email or contact support to restore your account.',
    ],
    'national_id' => [
        'required' => 'National ID is required.',
        'invalid' => 'Invalid National ID format.',
        'unique' => 'The National ID has already been taken.',
    ],
    'license_number' => [
        'required' => 'License number is required.',
        'unique' => 'The license number has already been taken.',
        'invalid' => 'Invalid license number format.',
    ],

    'category' => [
        'required' => 'Category type is required.',
        'invalid' => 'Invalid category type.',
    ],
    'plate_type' => [
        'required' => 'Vehicle plate type is required.',
        'invalid' => 'Invalid vehicle plate type.',
    ],
    'national_id' => [
        'digits' => 'National ID must be 14 or 16 digits.',
        'unique' => 'The National ID has already been taken.',
    ],
];
