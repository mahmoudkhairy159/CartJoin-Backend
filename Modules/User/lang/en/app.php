<?php

declare(strict_types=1);

return [
    'users' => [
        'users' => 'Users',
        'show' => 'Show Users',
        'create' => 'create a User',
        'update' => 'update a User',
        'destroy' => 'delete a User',
        'export' => 'export Users',
        'import' => 'import Users',
        'created-successfully' => 'User created successfully',
        'updated-successfully' => 'User updated successfully',
        'deleted-successfully' => 'User deleted successfully',
        'restored-successfully' => 'User restored successfully',
        'created-failed' => 'User created failed',
        'updated-failed' => 'User updated failed',
        'deleted-failed' => 'User deleted failed',
        'restored-failed' => 'User restore failed',
        'delete-account-successfully' => 'Account Deleted SuccessFully',
        'delete-account-failed' => 'Failed To Delete Account',
        'data-updated-successfully' => 'User data updated successfully',
        'is-active-updated-successfully' => 'User active status updated successfully',
        'is-active-updated-failed' => 'Failed to update user active status',
    ],

    'export' => [
        'no_users_found' => 'No users found to export.',
        'failed_to_start' => 'Failed to start export process.',
    ],

    'import' => [
        'failed_to_upload' => 'Failed to upload the import file.',
        'failed_to_start' => 'Failed to start import process.',
        'job_dispatched' => 'Import job has been dispatched successfully. Processing will begin shortly.',
        'preview_completed' => 'Import preview completed. No data was saved.',
        'file' => 'Import File',
        'chunk_size' => 'Chunk Size',
        'invalid_file_type' => 'Invalid file type. Only Excel and CSV files are supported.',
        'file_too_large' => 'File size must not exceed 10MB.',
    ],

    'validation' => [
        'corporate_tenant_employee_only' => 'Corporate tenants can only have Employee users.',
        'school_tenant_student_only' => 'School tenants can only have Student users.',
    ],

    'auth' => [
        /*
        |----------------------------------------------------------------------
        | OTP notification template keys — used by SendOtpNotification etc.
        | Response/exception messages have moved to auth::app.user.*
        |----------------------------------------------------------------------
        */
        'otp' => [
            'your_otp_code_is'              => 'Your OTP Code is : :otp',
            'otp_code_valid_for_x_minutes'   => 'This OTP Code is valid for :minutes minutes.',
            'otp_email_subject'              => 'OTP Code',
            'otp_code_sms_message'           => 'Your OTP Code is : :otp , This OTP Code is valid for :minutes minutes.',
            'greeting_message'               => 'Hello! Here is your verification code.',
            'ignore_message'                 => 'If you did not request this verification code, please ignore this email.',
            'footer_message'                 => 'This email was sent from :website. Please do not reply to this email.',
        ],
        'verification' => [
            'verification_failed'                       => 'Verification Failed',
            'already_verified'                          => 'Already Verified',
            'verified_successfully'                     => 'Verification Successfully',
            'cant_resend_verification_otp_code'         => 'Cant Resend Verification OTP Code',
            'verification_otp_code_resend_successfully' => 'Verification OTP Code Resend Successfully',
        ],
        'reset_password_otp' => [
            'subject'                       => 'Reset Your Password - OTP Code',
            'greeting_message'              => 'Hello! You requested to reset your password.',
            'your_otp_code_is'              => 'Your OTP Code is: :otp',
            'otp_code_valid_for_x_minutes'  => 'This OTP code is valid for :minutes minutes.',
            'ignore_message'                => 'If you did not request a password reset, please ignore this email.',
            'footer_message'                => 'This email was sent from :website. Please do not reply to this email.',
        ],
    ],
];
