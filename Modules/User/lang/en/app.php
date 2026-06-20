<?php

return [
    'users' => [
        'users' => 'Users',
        'user' => 'User',
        'show' => 'Show Users',
        'create' => 'create a User',
        'update' => 'update a User',
        'delete' => 'delete a User',
        'destroy' => 'delete a User',
        'created-successfully' => 'User created successfully',
        'updated-successfully' => 'User updated successfully',
        'deleted-successfully' => 'User deleted successfully',
        'restored-successfully' => 'User restored successfully',
        'created-failed' => 'User created failed',
        'updated-failed' => 'User updated failed',
        'deleted-failed' => 'User deleted failed',
        'restored-failed' => 'User restore failed',
        'delete-account-successfully' => 'Account Deleted SuccessFully',
        'delete-account-message' => 'Your account is marked for deletion if you want to restore your account, please contact support.',
        'delete-account-failed' => 'Failed To Delete Account',
        'data-updated-successfully' => 'User data updated successfully',

    ],

    'export' => [
        'no_users_found' => 'No users found to export.',
        'failed_to_start' => 'Failed to start export process.',
        'job_dispatched' => 'Export job has been dispatched successfully. You will be notified when it completes.',
    ],

    'import' => [
        'file_required' => 'Import file is required.',
        'file_invalid' => 'Please upload a valid file.',
        'file_type_invalid' => 'Only Excel (.xlsx, .xls) and CSV files are allowed.',
        'file_too_large' => 'File size must not exceed 10MB.',
        'chunk_size_invalid' => 'Chunk size must be a valid number.',
        'chunk_size_min' => 'Chunk size must be at least 10.',
        'chunk_size_max' => 'Chunk size must not exceed 1000.',
        'failed_to_upload' => 'Failed to upload the import file.',
        'failed_to_start' => 'Failed to start import process.',
        'job_dispatched' => 'Import job has been dispatched successfully. Processing will begin shortly.',
        'preview_completed' => 'Import preview completed. No data was saved.',
        'invalid_file_type' => 'Invalid file type. Only Excel and CSV files are supported.',
        'file' => 'Import File',
        'chunk_size' => 'Chunk Size',
    ],

    'validation' => [
        'corporate_tenant_employee_only' => 'Corporate tenants can only have Employee users.',
        'school_tenant_student_only' => 'School tenants can only have Student users.',
    ],

    'auth' => [
        'inactive-account-message' => 'Your account is currently inactive. Please contact support for assistance.',
        'blocked-account-message' => 'Your account has been blocked due to security concerns. Contact support to resolve the issue.',
        'deleted-account-message' => 'Your account is marked for deletion if you want to restore your account, please contact support.',

        'otp' => [
            'your_otp_code_is' => 'Your OTP Code is : :otp',
            'otp_code_valid_for_x_minutes' => 'This OTP Code is valid for :minutes minutes.',
            'otp_email_subject' => 'OTP Code',
            'invalid_otp' => 'Invalid otp',
            'valid_otp' => 'Valid otp',
            'cant_resend_otp_code' => 'Cant Resend OTP Code',
            'otp_code_resend_successfully' => 'OTP Code Resend Successfully',
            'already_sent_otp_code' => 'OTP code is already sent to your email',
            'otp_sent_successfully' => 'Your OTP Code sent successfully',
            'cant_send' => 'Cant Send OTP Code',
            'otp_code_sms_message' => 'Your OTP Code is : :otp , This OTP Code is valid for :minutes minutes.',
            'greeting_message' => 'Hello! Here is your verification code.',
            'ignore_message' => 'If you did not request this verification code, please ignore this email.',
            'footer_message' => 'This email was sent from :website. Please do not reply to this email.',
        ],
        'register' => [
            'success_register_message' => 'Registration successful, And The Verification code sent via sms.',
        ],
        'login' => [
            'invalid_email_or_password' => 'Invalid Email or Password',
            'invalid_credentials' => 'Invalid Credentials',
            'your_account_is_blocked' => 'Your Account is blocked',
            'your_account_is_inactive' => 'Your Account is inactive',
            'logged_in_successfully' => 'Logged In Successfully',
            'logged_in_successfully_and_Verification_code_sent' => 'Logged In Successfully And The Verification code sent via sms.',
        ],
        'verification' => [
            'invalid_otp' => 'Invalid otp',
            'verification_failed' => 'Verification Failed',
            'already_verified' => 'Already Verified',
            'verified_successfully' => 'Verification Successfully',
            'cant_resend_verification_otp_code' => 'Cant Resend Verification OTP Code',
            'verification_otp_code_resend_successfully' => 'Verification OTP Code Resend Successfully',
        ],
        'logout' => [
            'logout_successfully' => 'Logout Successfully',
            'logout_failed' => 'Unable to logout. Please try again.',
        ],
        'token' => [
            'refresh_success' => 'Token refreshed successfully.',
            'refresh_failed' => 'Unable to refresh token. Please try again.',
        ],
        'validation' => [
            'validation_error' => 'The given data was invalid.',
            'invalid_credentials' => 'The provided credentials are incorrect.',
        ],
        'password' => [
            'invalid_old_password' => 'Invalid Old Password',
            'updated_successfully' => 'Password Updated successfully',
        ],
        'reset-password' => [
            'reset-successfully' => 'Password Reset Successfully',
            'reset-failed' => 'Failure to reset password',
            'user-not-found' => 'User not found or inactive.',
        ],
        'social' => [
            'invalid_token' => 'The provided social login token is invalid.',
        ],
        'reset_password_otp' => [
            'subject' => 'Reset Your Password - OTP Code',
            'greeting_message' => 'Hello! You requested to reset your password.',
            'your_otp_code_is' => 'Your OTP Code is: :otp',
            'otp_code_valid_for_x_minutes' => 'This OTP code is valid for :minutes minutes.',
            'ignore_message' => 'If you did not request a password reset, please ignore this email.',
            'footer_message' => 'This email was sent from :website. Please do not reply to this email.',
        ],
    ],
    'rides' => [
        'no-current-ride' => 'No current ride found.',
        'current-ride-found' => 'Current ride found.',
    ],
];
