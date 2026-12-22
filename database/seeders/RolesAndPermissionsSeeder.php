<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $groups = [
            'members' => ['view-members', 'view-member-details', 'create-members', 'edit-members', 'delete-members', 'approve-members', 'export-members', 'manage-member-documents'],
            'committee' => ['view-committee', 'create-committee', 'edit-committee', 'delete-committee', 'assign-committee-members'],
            'chada' => ['view-chada', 'create-chada', 'collect-chada', 'edit-chada-payment', 'cancel-chada-payment', 'export-chada-report'],
            'projects' => ['view-projects', 'create-projects', 'edit-projects', 'delete-projects', 'approve-projects', 'manage-project-gallery', 'manage-project-documents'],
            'donations' => ['view-donations', 'manage-donations'],
            'help' => ['view-help-requests', 'manage-help-requests'],
            'accounting' => ['view-accounting', 'create-income', 'create-expense', 'edit-transactions', 'delete-transactions', 'view-financial-report', 'export-financial-report'],
            'adjustments' => ['approve-adjustments'],
            'categories' => ['manage-account-categories'],
            'notices' => ['view-notices', 'create-notices', 'edit-notices', 'delete-notices', 'publish-notices'],
            'dashboard' => ['view-admin-dashboard', 'view-treasurer-dashboard', 'view-member-dashboard', 'view-committee-dashboard'],
            'system' => ['manage-settings', 'manage-roles', 'manage-permissions', 'manage-system-configurations', 'view-audit-logs'],
        ];

        $all = array_values(array_unique(array_merge(...array_values($groups))));
        foreach ($all as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        $roles = [
            'Super Admin' => $all,
            'Admin' => array_merge($groups['members'], $groups['committee'], $groups['projects'], $groups['donations'], $groups['help'], $groups['notices'], $groups['adjustments'], $groups['categories'], ['view-chada', 'view-accounting', 'view-financial-report', 'view-admin-dashboard', 'view-audit-logs']),
            'Treasurer' => array_merge($groups['chada'], $groups['donations'], $groups['accounting'], $groups['categories'], ['view-projects', 'view-treasurer-dashboard']),
            'Committee Member' => array_merge(['view-members', 'view-member-details', 'view-committee', 'view-projects', 'create-projects', 'edit-projects', 'view-donations', 'view-help-requests', 'view-notices', 'create-notices', 'view-committee-dashboard']),
            'Advisor' => ['view-projects', 'view-financial-report', 'view-committee', 'view-member-dashboard'],
            'Member' => ['view-projects', 'view-notices', 'view-chada', 'view-member-dashboard'],
        ];

        foreach ($roles as $name => $permissions) {
            Role::findOrCreate($name, 'web')->syncPermissions(array_unique($permissions));
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
