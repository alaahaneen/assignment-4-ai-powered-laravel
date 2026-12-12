<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Audit finding D1: list pages filter by account_id and sort by name, but only
 * single-column account_id indexes existed, so every page sorted the whole
 * account in a temp B-tree before LIMIT. These composite indexes match the
 * WHERE + ORDER BY of the list/dropdown queries so they read rows in order.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            // Contact::scopeOrderByName(): WHERE account_id = ? ORDER BY last_name, first_name
            $table->index(['account_id', 'last_name', 'first_name'], 'contacts_account_name_index');
        });

        Schema::table('organizations', function (Blueprint $table) {
            // OrganizationsController::index() and the contact form dropdown: ORDER BY name
            $table->index(['account_id', 'name'], 'organizations_account_name_index');
        });
    }

    public function down(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->dropIndex('contacts_account_name_index');
        });

        Schema::table('organizations', function (Blueprint $table) {
            $table->dropIndex('organizations_account_name_index');
        });
    }
};
