<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            'investor.portal.access' => 'Access investor portal', 'investor.profile.read' => 'Read own investor profile', 'investor.portfolio.read' => 'Read own portfolio', 'investor.statements.read' => 'Read own statements', 'investor.documents.manage' => 'Manage own investor documents',
            'trading.access' => 'Access trading workspace', 'trading.orders.create' => 'Create trade orders', 'trading.orders.approve' => 'Approve trade orders', 'trading.profile.create.own' => 'Create own trader profile', 'trading.profile.submit.own' => 'Submit own trader profile', 'trading.profile.read.own' => 'Read own trader profile', 'trading.mandates.read.own' => 'Read own assigned mandates', 'trading.activity.create.own' => 'Create own trader activity records', 'trading.activity.submit.own' => 'Submit own trader activity records', 'trading.activity.read.own' => 'Read own trader activity records', 'trading.activity.management.read' => 'Read trader activity management register', 'trading.activity.verify' => 'Independently verify trader activity records', 'trading.management.read' => 'Read trader management register', 'trading.profiles.review' => 'Independently review trader profiles', 'trading.profiles.suspend' => 'Suspend approved trader profiles', 'trading.mandates.manage' => 'Create and manage trading mandates', 'trading.mandates.review' => 'Independently review trading mandates', 'trading.assignments.manage' => 'Create and manage trader mandate assignments', 'trading.assignments.review' => 'Independently review trader mandate assignments',
            'management.access' => 'Access management workspace', 'management.reports.read' => 'Read management reports', 'users.manage' => 'Manage platform user accounts', 'roles.manage' => 'Manage roles and permissions',
            'compliance.access' => 'Access compliance workspace', 'compliance.cases.read' => 'Read compliance cases', 'compliance.cases.create' => 'Create compliance cases', 'compliance.cases.manage' => 'Manage assigned compliance cases', 'compliance.cases.assign' => 'Assign compliance cases', 'compliance.cases.note' => 'Add internal compliance case notes', 'compliance.cases.close' => 'Independently close resolved compliance cases',
            'finance.access' => 'Access finance workspace', 'finance.reports.read' => 'Read posted-ledger financial analytics', 'treasury.access' => 'Access treasury workspace', 'treasury.accounts.manage' => 'Manage treasury bank account registry', 'treasury.statements.import' => 'Import bank and custodian statements', 'treasury.reconciliation.manage' => 'Prepare reconciliations', 'treasury.reconciliation.review' => 'Review reconciliations', 'finance.ledger.read' => 'Read financial ledger', 'finance.ledger.draft' => 'Create draft journal entries', 'finance.ledger.post' => 'Post independently approved journal entries', 'finance.ledger.review' => 'Review and approve journal entries', 'finance.accounts.manage' => 'Manage chart of accounts', 'finance.periods.manage' => 'Manage accounting periods', 'finance.reconciliation.manage' => 'Manage reconciliations', 'finance.company_items.read' => 'Read company revenue and expense items', 'finance.company_items.create' => 'Create company revenue and expense items', 'finance.company_items.submit' => 'Submit company revenue and expense items', 'finance.company_items.approve' => 'Independently approve company revenue and expense items', 'finance.company_items.post' => 'Create and link company financial ledger journals', 'finance.company_items.evidence.upload' => 'Upload company financial evidence', 'finance.company_items.evidence.read' => 'Read company financial evidence', 'finance.company_items.cancel' => 'Cancel own unposted company financial items',
            'operations.access' => 'Access operations workspace', 'risk.access' => 'Access risk workspace', 'risk.limits.manage' => 'Manage risk limits', 'risk.controls.create' => 'Create draft risk controls', 'risk.controls.review' => 'Independently review risk controls', 'risk.controls.retire' => 'Retire approved risk controls', 'risk.observations.record' => 'Record source-labelled risk observations', 'risk.observations.verify' => 'Independently verify risk observations', 'risk.observations.review' => 'Review and close risk observations', 'audit.read' => 'Read audit records',
        ];
        $records = [];
        foreach ($permissions as $slug => $name) {
            $records[$slug] = Permission::updateOrCreate(['slug' => $slug], ['name' => $name]);
        }
        $roles = [
            'super-admin' => ['name' => 'Super Administrator', 'permissions' => array_keys($permissions)],
            'management' => ['name' => 'Management', 'permissions' => ['management.access', 'management.reports.read', 'trading.access', 'trading.management.read', 'trading.mandates.manage', 'trading.mandates.review', 'trading.assignments.manage', 'trading.assignments.review', 'trading.profiles.review', 'trading.profiles.suspend', 'trading.activity.management.read', 'trading.activity.verify', 'investor.portfolio.read', 'risk.access', 'risk.controls.review', 'risk.controls.retire', 'risk.observations.verify', 'risk.observations.review', 'compliance.access', 'compliance.cases.read', 'compliance.cases.assign', 'compliance.cases.note', 'compliance.cases.close', 'audit.read']],
            'investor' => ['name' => 'Investor', 'permissions' => ['investor.portal.access', 'investor.profile.read', 'investor.portfolio.read', 'investor.statements.read', 'investor.documents.manage']],
            'trader' => ['name' => 'Trader', 'permissions' => ['trading.access', 'trading.profile.create.own', 'trading.profile.submit.own', 'trading.profile.read.own', 'trading.mandates.read.own', 'trading.activity.create.own', 'trading.activity.submit.own', 'trading.activity.read.own']],
            'compliance' => ['name' => 'Compliance Officer', 'permissions' => ['compliance.access', 'compliance.cases.read', 'compliance.cases.create', 'compliance.cases.manage', 'compliance.cases.assign', 'compliance.cases.note', 'audit.read']],
            'finance' => ['name' => 'Finance Officer', 'permissions' => ['finance.access', 'finance.reports.read', 'finance.ledger.read', 'finance.ledger.draft', 'finance.ledger.review', 'finance.accounts.manage', 'finance.periods.manage', 'finance.reconciliation.manage', 'finance.company_items.read', 'finance.company_items.create', 'finance.company_items.submit', 'finance.company_items.approve', 'finance.company_items.evidence.upload', 'finance.company_items.evidence.read', 'finance.company_items.cancel', 'treasury.access', 'treasury.accounts.manage', 'treasury.statements.import', 'treasury.reconciliation.manage', 'treasury.reconciliation.review', 'audit.read']],
            'operations' => ['name' => 'Operations', 'permissions' => ['operations.access', 'investor.profile.read', 'investor.documents.manage']],
            'risk-officer' => ['name' => 'Risk Officer', 'permissions' => ['risk.access', 'risk.limits.manage', 'risk.controls.create', 'risk.controls.review', 'risk.controls.retire', 'risk.observations.record', 'risk.observations.verify', 'risk.observations.review', 'audit.read']],
        ];
        foreach ($roles as $slug => $definition) {
            $role = Role::updateOrCreate(['slug' => $slug], ['name' => $definition['name'], 'is_system' => true]);
            $role->permissions()->sync(collect($definition['permissions'])->map(fn ($key) => $records[$key]->id)->all());
        }
    }
}
