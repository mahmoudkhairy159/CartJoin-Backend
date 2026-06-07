<?php

declare(strict_types=1);

namespace Modules\Admin\App\Observers;

use Illuminate\Support\Facades\Auth;
use Modules\Admin\App\Models\Admin;

class AdminObserver
{
    /**
     * Handle the Admin "creating" event.
     * Generate username if not provided.
     */
    public function creating(Admin $admin): void
    {
        $admin->created_by = Auth::id();
        // Generate username if not provided
        if (empty($admin->username)) {
            $admin->username = $this->generateUniqueUsername($admin->name);
        }
    }
    /**
     * Handle the Admin "updating" event.
     */
    public function updating(Admin $admin): void
    {
        $admin->updated_by = Auth::id();
    }

    /**
     * Generate a unique username based on the admin's name
     *
     * @param string $name
     * @return string
     */
    private function generateUniqueUsername(string $name): string
    {
        // Clean the name: remove special characters, convert to lowercase, replace spaces with underscores
        $baseUsername = strtolower(preg_replace('/[^a-zA-Z0-9\s]/', '', $name));
        $baseUsername = preg_replace('/\s+/', '_', trim($baseUsername));

        // Ensure minimum length of 6 characters
        if (strlen($baseUsername) < 6) {
            $baseUsername = $baseUsername . '_admin';
        }

        // Truncate to maximum 250 characters to leave room for suffix
        $baseUsername = substr($baseUsername, 0, 250);

        $username = $baseUsername;
        $counter = 1;

        // Keep generating until we find a unique username
        while (Admin::where('username', $username)->exists()) {
            $suffix = '_' . $counter;
            $maxLength = 256 - strlen($suffix);
            $username = substr($baseUsername, 0, $maxLength) . $suffix;
            $counter++;
        }

        return $username;
    }
}
