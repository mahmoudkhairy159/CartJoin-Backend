<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Auth Module — English translations
|--------------------------------------------------------------------------
| Keys are organised by guard: admin, tenant, user, vendor.
| All Auth controllers/services reference auth::app.{guard}.{section}.{key}.
*/

return [

    // -------------------------------------------------------------------------
    // Admin guard
    // -------------------------------------------------------------------------
    'admin' => [
        'login' => [
            'success' => 'Logged in successfully.',
            'failed' => 'The provided credentials are incorrect.',
            'validation_error' => 'The given data was invalid.',
            'invalid_identity_or_password' => 'Invalid identity or password.',
            'account_blocked' => 'Your account has been blocked.',
            'account_inactive' => 'Your account is inactive.',
            'temporarily_blocked' => 'Your account is temporarily blocked due to multiple failed login attempts. Please try again after 2 minutes.',
            'too_many_attempts' => 'Too many login attempts. Please try again later.',
        ],
        'logout' => [
            'success' => 'Logged out successfully.',
        ],
        'profile' => [
            'retrieved_successfully' => 'Admin profile retrieved successfully.',
            'updated_successfully' => 'Profile updated successfully.',
        ],
        'password' => [
            'old-password-incorrect' => 'The old password you entered is incorrect.',
            'updated' => 'Password updated successfully.',
        ],
        'account' => [
            'delete-successfully' => 'Account deleted successfully.',
            'delete-failed' => 'Failed to delete account.',
        ],
        'token' => [
            'refresh_success' => 'Token refreshed successfully.',
            'refresh_failed' => 'Unable to refresh the session. Please sign in again.',
        ],
        'otp' => [
            'already_sent_otp_code' => 'A verification code has already been sent to your email.',
            'otp_code_resend_successfully' => 'Verification code resent successfully.',
            'cant_resend_otp_code' => 'You cannot resend the verification code until 5 minutes have passed.',
            'invalid_otp' => 'Invalid verification code.',
            'valid_otp' => 'Verification code is valid.',
        ],
        'forgotPassword' => [
            'not_found' => 'No admin account found with this email address.',
            'otp_code_email_sent_successfully' => 'Password reset code sent.',
        ],
        'resetPassword' => [
            'reset-successfully' => 'Password reset successfully.',
            'reset-failed' => 'Unable to reset password. Please try again later.',
        ],
        'fcm-token' => [
            'updated-successfully' => 'Push notification token updated successfully.',
            'updated-failed' => 'Unable to update push notification token. Please try again.',
            'retrieved-successfully' => 'Push notification token retrieved successfully.',
        ],
    ],

    // -------------------------------------------------------------------------
    // Tenant guard
    // -------------------------------------------------------------------------
    'tenant' => [
        'login' => [
            'success' => 'Logged in successfully.',
            'invalid-credentials' => 'Invalid email or password.',
            'account-blocked' => 'Your account has been blocked.',
            'account-inactive' => 'Your account is inactive.',
            'account-temporarily-blocked' => 'Your account is temporarily blocked due to multiple failed login attempts. Please try again after 2 minutes.',
        ],
        'profile' => [
            'updated' => 'Profile updated successfully.',
        ],
        'password' => [
            'old-password-incorrect' => 'The old password you entered is incorrect.',
            'updated' => 'Password updated successfully.',
        ],
        'logout' => [
            'success' => 'Logged out successfully.',
        ],
        'token' => [
            'refreshed' => 'Token refreshed successfully.',
            'refresh_failed' => 'Unable to refresh the session. Please sign in again.',
            'test-generated' => 'Test token generated successfully.',
        ],
        'fcm-token' => [
            'updated-successfully' => 'Push notification token updated successfully.',
            'updated-failed' => 'Unable to update push notification token. Please try again.',
        ],
        'account' => [
            'delete-successfully' => 'Account deleted successfully.',
            'delete-failed' => 'Failed to delete account.',
            'delete-message' => 'Your account is marked for deletion. To restore it, please contact support.',
        ],
        'otp' => [
            'otp_code_resend_successfully' => 'Verification code resent successfully.',
            'cant_resend_otp_code' => 'You cannot resend the verification code yet. Please wait a few minutes.',
            'invalid_otp' => 'Invalid verification code.',
            'valid_otp' => 'Verification code is valid.',
            'email' => [
                'subject' => 'Your verification code',
                'greeting' => 'Use this code to verify your store account.',
                'code_label' => 'Verification code',
                'valid_for' => 'This code is valid for :minutes minutes.',
                'security_title' => 'Keep your code private',
                'ignore' => 'Do not share this code. If you did not request it, you can ignore this email.',
                'footer' => 'Sent by :website. Please do not reply to this email.',
            ],
        ],
        'forgotPassword' => [
            'not_found' => 'No store admin account found with this email address.',
            'admin_not_found' => 'No admin account found with this email address.',
            'otp_code_email_sent_successfully' => 'Password reset code sent.',
        ],
        'resetPassword' => [
            'reset-successfully' => 'Password reset successfully.',
            'reset-failed' => 'Unable to reset password. Please try again later.',
        ],
    ],

    // -------------------------------------------------------------------------
    // User guard
    // -------------------------------------------------------------------------
    'user' => [
        'login' => [
            'success' => 'Logged in successfully.',
            'invalid_credentials' => 'The provided credentials are incorrect.',
            'validation_error' => 'The given data was invalid.',
            'account_blocked' => 'Your account has been blocked due to security concerns. Please contact support.',
            'account_inactive' => 'Your account is currently inactive. Please contact support for assistance.',
            'deleted_account' => 'Your account is marked for deletion. To restore it, please contact support.',
            // REQ-026-003 — User guard now locks after repeated failures like
            // the other three guards (previously it had no lockout at all).
            'temporarily_blocked' => 'Your account is temporarily blocked due to multiple failed login attempts. Please try again after 2 minutes.',
            // SEC-001 — imported accounts must complete password setup (via the
            // forgot-password OTP flow) before they can receive a normal session.
            'password_setup_required' => 'You must set a new password before logging in. Please use the "Forgot password" option to continue.',
        ],
        'logout' => [
            'success' => 'Logged out successfully.',
        ],
        'token' => [
            'refresh_success' => 'Token refreshed successfully.',
            'refresh_failed' => 'Unable to refresh token. Please try again.',
        ],
        'fcm-token' => [
            'updated-successfully' => 'Push notification token updated successfully.',
        ],
        'account' => [
            'delete-successfully' => 'Account deleted successfully.',
            'delete-failed' => 'Failed to delete account.',
            'deleted-message' => 'Your account is marked for deletion. To restore it, please contact support.',
        ],
        'password' => [
            'updated_successfully' => 'Password updated successfully.',
            'invalid_old_password' => 'The old password you entered is incorrect.',
        ],
        'verification' => [
            'disabled' => 'Email verification is currently disabled.',
            'invalid_otp' => 'Invalid verification code.',
        ],
        'otp' => [
            'sent_successfully' => 'Verification code sent successfully.',
            'cant_send' => 'Unable to send verification code. Please try again.',
            'invalid_otp' => 'Invalid verification code.',
            'valid_otp' => 'Verification code is valid.',
            'email' => [
                'subject' => 'Your verification code',
                'greeting' => 'Use this code to continue with your account.',
                'your_code_is' => 'Your verification code is :otp.',
                'code_label' => 'Verification code',
                'valid_for' => 'This code is valid for :minutes minutes.',
                'security_title' => 'Keep your code private',
                'ignore' => 'Do not share this code. If you did not request it, you can ignore this email.',
                'footer' => 'Sent by :website. Please do not reply to this email.',
            ],
        ],
        'social' => [
            'invalid_token' => 'The provided social login token is invalid or has expired.',
            // REQ-026-005 — callback() now routes through the service; the
            // generic failure message replaces the previous raw JSON body.
            'failed' => 'Social login failed.',
            // SEC-002 — providers that return no email cannot be matched or
            // created safely, so the flow is rejected rather than guessed.
            'email_required' => 'This social account did not provide an email address, which is required to sign in.',
            'existing_account' => 'Sign in to your existing account before linking a new provider.',
        ],
        'resetPassword' => [
            'not_found' => 'No account found with the provided identity.',
            'reset-successfully' => 'Password reset successfully.',
            'reset-failed' => 'Unable to reset password. Please try again later.',
            'email' => [
                'subject' => 'Reset your password',
                'greeting' => 'Use this code to reset your password.',
                'your_code_is' => 'Your password reset code is :otp.',
                'code_label' => 'Password reset code',
                'valid_for' => 'This code is valid for :minutes minutes.',
                'security_title' => 'Keep your code private',
                'ignore' => 'Do not share this code. If you did not request a password reset, you can ignore this email.',
                'footer' => 'Sent by :website. Please do not reply to this email.',
            ],
        ],
    ],

    // -------------------------------------------------------------------------
    // Vendor guard
    // -------------------------------------------------------------------------
    'vendor' => [
        'not-implemented' => 'Vendor authentication is not yet available.',
        'login' => [
            'success' => 'Logged in successfully.',
            'invalid-credentials' => 'Invalid email or password.',
            'account-blocked' => 'Your account has been blocked.',
            'account-inactive' => 'Your account is inactive.',
            'account-temporarily-blocked' => 'Your account is temporarily blocked due to multiple failed login attempts. Please try again after 2 minutes.',
        ],
        'profile' => [
            'updated' => 'Profile updated successfully.',
        ],
        'password' => [
            'old-password-incorrect' => 'The old password you entered is incorrect.',
            'updated' => 'Password updated successfully.',
        ],
        'logout' => [
            'success' => 'Logged out successfully.',
        ],
        'token' => [
            'refreshed' => 'Token refreshed successfully.',
            'refresh_failed' => 'Unable to refresh the session. Please sign in again.',
        ],
        'fcm-token' => [
            'updated-successfully' => 'Push notification token updated successfully.',
            'updated-failed' => 'Unable to update push notification token. Please try again.',
        ],
        'account' => [
            'delete-successfully' => 'Account deleted successfully.',
            'delete-failed' => 'Failed to delete account.',
            'delete-message' => 'Your account is marked for deletion. To restore it, please contact support.',
        ],
        'otp' => [
            'already_sent_otp_code' => 'A verification code has already been sent to your email.',
            'otp_code_resend_successfully' => 'Verification code resent successfully.',
            'cant_resend_otp_code' => 'You cannot resend the verification code yet. Please wait a few minutes.',
            'invalid_otp' => 'Invalid verification code.',
            'valid_otp' => 'Verification code is valid.',
        ],
        'forgotPassword' => [
            'not_found' => 'No vendor admin account found with this email address.',
            'admin_not_found' => 'No admin account found with this email address.',
            'otp_code_email_sent_successfully' => 'Password reset code sent.',
        ],
        'resetPassword' => [
            'reset-successfully' => 'Password reset successfully.',
            'reset-failed' => 'Unable to reset password. Please try again later.',
            'email' => [
                'subject' => 'Reset your password',
            ],
        ],
        'auth' => [
            'logout-success' => 'Logged out successfully.',
            'token-refreshed' => 'Token refreshed successfully.',
        ],
    ],
    'mail' => [
        'heading' => 'Account update',
        'error_heading' => 'Unable to complete your request',
        'salutation' => 'From the team at',
        'footer' => 'All rights reserved',
    ],
];
