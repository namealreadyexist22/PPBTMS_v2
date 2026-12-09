<?php

use App\Core\Http\Controllers\AvatarController;
use App\Core\Http\Controllers\LogController;
use App\Core\Http\Controllers\LookupController;
use App\Core\Http\Controllers\MenuController;
use App\Core\Http\Controllers\NotificationController;
use App\Core\Http\Controllers\OfficeController;
use App\Core\Http\Controllers\RoleController;
use App\Core\Http\Controllers\SettingsController;
use App\Core\Http\Controllers\UserAccessController;
use App\Core\Http\Controllers\UserController;
use App\Http\Controllers\BackEnd\LoginController;
use App\Http\Controllers\BackEnd\MainController;
use App\Http\Controllers\Procurement\AoqController;
use App\Http\Controllers\Procurement\AppController;
use App\Http\Controllers\Procurement\BudgetAllocationController;
use App\Http\Controllers\Procurement\StandardItemController;
use App\Http\Controllers\Procurement\DivisionPpmpController;
use App\Http\Controllers\Procurement\ItemRequestController;
use App\Http\Controllers\Procurement\PpmpController;
use App\Http\Controllers\Procurement\PurchaseRequestController;
use App\Http\Controllers\Procurement\RfqController;
use App\Http\Controllers\Procurement\BiddingController;
use App\Http\Controllers\Procurement\PrReceivingController;
use App\Http\Controllers\Procurement\SupplierController;
use App\Http\Controllers\Procurement\TwgController;
use App\Http\Controllers\Procurement\OfficialsController;
use Illuminate\Support\Facades\Route;

    Route::get('/', function () {
        return redirect()->route('auth.login');
    });

    Route::group(['prefix' => 'auth', 'as' => 'auth.'], function() {
        // Add ->middleware('guest') to these two routes
        Route::get('/login', [LoginController::class, 'showLoginForm'])
            ->middleware('portal.guest')
            ->name('login');

        Route::post('/login', [LoginController::class, 'login'])
            ->middleware('portal.guest')
            ->name('attempt');

        Route::post('/google', [LoginController::class, 'redirectToGoogle'])
            ->name('redirect');

        Route::get('/google/callback', [LoginController::class, 'handleGoogleCallback'])
            ->name('callback');

        // Do NOT add guest middleware to logout, otherwise logged-in users can't log out!
        Route::post('/logout', [LoginController::class, 'logout'])
            ->name('logout');
    });

    Route::prefix('app')
        ->as('app.')
        ->middleware(['portal.auth']) // 'web' is already applied automatically in web.php
    ->group(function () {

        Route::get('main/home', [MainController::class, 'main_home'])->name('main.home');
        Route::match(['get','post'],'main/profile', [MainController::class, 'main_profile'])->name('main.profile');

        Route::get('users/{user}/avatar', [AvatarController::class, 'show'])->name('users.avatar');
        Route::get('users/avatar/default', [AvatarController::class, 'default'])->name('users.avatar.default');

    });


    Route::prefix('core')
        ->as('core.')
        ->middleware(['portal.auth'])
    ->group(function () {

        Route::middleware('perm:manage users')->group(function () {
            Route::get('users', [UserController::class, 'main_user'])->name('users.index');
            Route::get('users/entry', [UserController::class, 'user_entry'])->name('users.entry');
            Route::post('users/store', [UserController::class, 'user_store'])->name('users.store');


            Route::get('users/cpass', [UserController::class, 'user_cpass'])->name('users.cpass');
            Route::post('users/upass', [UserController::class, 'user_upass'])->name('users.upass');
            Route::post('users/ustat', [UserController::class, 'user_ustat'])->name('users.ustat');
            
            Route::delete('users/destroy', [UserController::class, 'user_destroy'])->name('users.destroy')->middleware('perm:menu.manage-users-destroy');
        });
            
        Route::middleware('perm:manage access')->group(function () {
            Route::get('access', [UserAccessController::class, 'index'])->name('access.index');
            Route::put('users/{user}/access', [UserAccessController::class, 'update'])->name('access.update');
        });

        Route::middleware('perm:manage lookups')->group(function () {
            Route::get('lookups', [LookupController::class, 'index'])->name('lookups.index');
            Route::post('lookups/store', [LookupController::class, 'store'])->name('lookups.store');
            Route::delete('lookups/destroy', [LookupController::class, 'destroy'])->name('lookups.destroy');
        });

        Route::middleware('perm:manage offices')->group(function () {
            Route::get('offices', [OfficeController::class, 'index'])->name('offices.index');
            Route::get('offices/entry', [OfficeController::class, 'entry'])->name('offices.entry');
            Route::post('offices/store', [OfficeController::class, 'store'])->name('offices.store');

            Route::delete('offices/destroy', [OfficeController::class, 'destroy'])->name('offices.destroy')->middleware('perm:menu.offices-destroy');
        });

        Route::middleware('perm:manage menus')->group(function () {
            Route::get('menus', [MenuController::class, 'index'])->name('menus.index');
            Route::get('menus/data', [MenuController::class, 'data'])->name('menus.data');
            Route::get('menus/entry', [MenuController::class, 'entry'])->name('menus.entry');
            Route::post('menus', [MenuController::class, 'store'])->name('menus.store');
            Route::put('menus/{menu}', [MenuController::class, 'update'])->name('menus.update');
            Route::get('menus/{menu}/submenus', [MenuController::class, 'submenus'])->name('menus.submenus');
            
            Route::delete('menus/{menu}', [MenuController::class, 'destroy'])->name('menus.destroy')->middleware('perm:menu.menu-management-destroy');
        });

        Route::middleware('perm:manage roles')->group(function () {
            Route::get('roles', [RoleController::class, 'index'])->name('roles.index');
            Route::get('roles/data', [RoleController::class, 'data'])->name('roles.data');
            Route::get('roles/entry', [RoleController::class, 'entry'])->name('roles.entry');
            Route::get('roles/{role}/permissions', [RoleController::class, 'permissions'])->name('roles.permissions');
            Route::post('roles', [RoleController::class, 'store'])->name('roles.store');
            Route::put('roles/{role}/permissions', [RoleController::class, 'updatePermissions'])->name('roles.permissions.update');

            Route::delete('roles/{role}', [RoleController::class, 'destroy'])->name('roles.destroy')->middleware('perm:menu.roles-permissions-destroy');
        });

        // Activity Logs has no "manage" permission of its own: its page permission guards it
        Route::middleware('perm:menu.activity-logs')->group(function () {
            Route::get('logs', [LogController::class, 'index'])->name('logs.index');
            Route::delete('logs', [LogController::class, 'clear'])->name('logs.clear')->middleware('perm:menu.activity-logs-clear');
        });

        Route::middleware('perm:manage settings')->group(function () {
            Route::get('settings', [SettingsController::class, 'index'])->name('settings.index');
            Route::put('settings', [SettingsController::class, 'update'])->name('settings.update');
        });

        Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::post('notifications/{id}/read', [NotificationController::class, 'markRead'])->name('notifications.read');
        Route::post('notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');

    });

    Route::prefix('procurement')
        ->as('procurement.')
        ->middleware(['portal.auth'])
    ->group(function () {

        // Budget allocation per office (Budget officer)
        Route::middleware('perm:manage budget')->group(function () {
            Route::get('budget', [BudgetAllocationController::class, 'index'])->name('budget.index');
            Route::post('budget/store', [BudgetAllocationController::class, 'store'])->name('budget.store');
            Route::post('budget/personnel-services', [BudgetAllocationController::class, 'storePersonnelServices'])->name('budget.personnel-services');
            Route::post('budget/amendment-periods', [BudgetAllocationController::class, 'storeAmendmentPeriod'])->name('budget.amendment-periods.store');
            Route::delete('budget/amendment-periods', [BudgetAllocationController::class, 'destroyAmendmentPeriod'])->name('budget.amendment-periods.destroy');
            // The budget call: when Budget Proposals are written and submitted
            Route::post('budget/proposal-period', [BudgetAllocationController::class, 'storeProposalPeriod'])->name('budget.proposal-period.store');
            Route::delete('budget/proposal-period', [BudgetAllocationController::class, 'destroyProposalPeriod'])->name('budget.proposal-period.destroy');
            // Corporate Operating Budget printouts
            Route::get('budget/cob/breakdown', [\App\Http\Controllers\Procurement\CobReportController::class, 'breakdown'])->name('budget.cob.breakdown');
            Route::get('budget/cob/organization', [\App\Http\Controllers\Procurement\CobReportController::class, 'organization'])->name('budget.cob.organization');
            Route::get('budget/cob/{department}', [\App\Http\Controllers\Procurement\CobReportController::class, 'proposal'])->name('budget.cob.proposal');
        });

        // Budget Proposal of a department (PAPs, budget lines, performance targets); the evaluator gives the PAP codes.
        // Who may see / change each one is checked in the controller.
        Route::middleware('perm:manage budget proposals|evaluate budget proposals|manage budget')
            ->controller(\App\Http\Controllers\Procurement\BudgetProposalController::class)->group(function () {
                Route::get('budget-proposals', 'index')->name('budget-proposals.index');
                Route::post('budget-proposals', 'open')->name('budget-proposals.open');
                Route::get('budget-proposals/review', 'review')->name('budget-proposals.review');   // before {proposal}
                Route::get('budget-proposals/{proposal}', 'show')->name('budget-proposals.show');
                Route::get('budget-proposals/{proposal}/print', 'print')->name('budget-proposals.print');
                Route::post('budget-proposals/{proposal}/paps', 'papStore')->name('budget-proposals.paps.store');
                Route::delete('budget-proposals/{proposal}/paps', 'papDestroy')->name('budget-proposals.paps.destroy');
                Route::get('budget-proposals/{proposal}/paps/{pap}/performance', 'performance')->whereNumber('pap')->name('budget-proposals.performance');
                Route::post('budget-proposals/{proposal}/paps/{pap}/performance', 'performanceStore')->whereNumber('pap')->name('budget-proposals.performance.store');
                Route::get('budget-proposals/{proposal}/lines/entry', 'lineEntry')->name('budget-proposals.lines.entry');
                Route::post('budget-proposals/{proposal}/lines', 'lineStore')->name('budget-proposals.lines.store');
                Route::delete('budget-proposals/{proposal}/lines', 'lineDestroy')->name('budget-proposals.lines.destroy');
                Route::post('budget-proposals/{proposal}/submit', 'submit')->name('budget-proposals.submit');
                Route::post('budget-proposals/{proposal}/codes', 'codes')->name('budget-proposals.codes');
                Route::post('budget-proposals/{proposal}/note', 'note')->name('budget-proposals.note');
                Route::post('budget-proposals/{proposal}/evaluate', 'evaluate')->name('budget-proposals.evaluate');
                Route::post('budget-proposals/{proposal}/return', 'returnToDepartment')->name('budget-proposals.return');
                Route::post('budget-proposals/{proposal}/submitters', 'submitters')->name('budget-proposals.submitters');
            });

        // Standard items (articles with standard cost and TWG specifications)
        Route::middleware('perm:manage items')->group(function () {
            Route::get('items', [StandardItemController::class, 'index'])->name('items.index');
            Route::get('items/entry', [StandardItemController::class, 'entry'])->name('items.entry');
            Route::post('items/store', [StandardItemController::class, 'store'])->name('items.store');
            Route::delete('items/destroy', [StandardItemController::class, 'destroy'])->name('items.destroy');
        });

        // Item requests: an office asks the office that procures an item; that office approves into its PPMP distribution
        Route::middleware('perm:manage ppmp')->group(function () {
            Route::get('item-requests', [ItemRequestController::class, 'index'])->name('item-requests.index');
            Route::get('item-requests/entry', [ItemRequestController::class, 'entry'])->name('item-requests.entry');
            Route::post('item-requests', [ItemRequestController::class, 'store'])->name('item-requests.store');
            Route::get('item-requests/{itemRequest}', [ItemRequestController::class, 'show'])->name('item-requests.show');
            Route::post('item-requests/{itemRequest}/cancel', [ItemRequestController::class, 'cancel'])->name('item-requests.cancel');
            Route::get('item-requests/{itemRequest}/decide', [ItemRequestController::class, 'decideEntry'])->name('item-requests.decide-entry');
            Route::post('item-requests/{itemRequest}/decide', [ItemRequestController::class, 'decide'])->name('item-requests.decide');
        });

        // Supplier directory (picked on the AOQ)
        Route::middleware('perm:manage suppliers')->group(function () {
            Route::get('suppliers', [SupplierController::class, 'index'])->name('suppliers.index');
            Route::get('suppliers/entry', [SupplierController::class, 'entry'])->name('suppliers.entry');
            Route::post('suppliers/store', [SupplierController::class, 'store'])->name('suppliers.store');
            Route::delete('suppliers/destroy', [SupplierController::class, 'destroy'])->name('suppliers.destroy');
        });

        // Annual Procurement Plan (per fiscal year and region)
        Route::middleware('perm:manage app')->group(function () {
            Route::get('app', [AppController::class, 'index'])->name('app.index');
            Route::post('app/store', [AppController::class, 'store'])->name('app.store');
            Route::post('app/signatories', [AppController::class, 'signatories'])->name('app.signatories');
            Route::get('app/{app}', [AppController::class, 'show'])->name('app.show');
            Route::get('app/{app}/print', [AppController::class, 'print'])->name('app.print');
            Route::post('app/{app}/generate', [AppController::class, 'generate'])->name('app.generate');
            Route::post('app/{app}/group', [AppController::class, 'group'])->name('app.group');
            Route::post('app/{app}/ungroup', [AppController::class, 'ungroup'])->name('app.ungroup');
            Route::get('app/{app}/lines/entry', [AppController::class, 'lineEntry'])->name('app.lines.entry');
            Route::post('app/{app}/lines/store', [AppController::class, 'lineStore'])->name('app.lines.store');
            Route::delete('app/{app}/lines/destroy', [AppController::class, 'lineDestroy'])->name('app.lines.destroy');
            Route::post('app/{app}/submit', [AppController::class, 'submit'])->name('app.submit');
            Route::post('app/{app}/recommend', [AppController::class, 'recommend'])->name('app.recommend');
            Route::post('app/{app}/approve', [AppController::class, 'approve'])->name('app.approve');
            Route::post('app/{app}/return', [AppController::class, 'returnToSecretariat'])->name('app.return');
            Route::post('app/{app}/update-version', [AppController::class, 'createUpdated'])->name('app.update-version');
        });

        // Purchase Requests (PR) and Job Requests (JR); {purchaseRequest} is the uuid
        Route::middleware('perm:manage requests')->group(function () {
            Route::get('requests', [PurchaseRequestController::class, 'index'])->name('requests.index');
            Route::get('requests/entry', [PurchaseRequestController::class, 'entry'])->name('requests.entry');
            Route::post('requests/store', [PurchaseRequestController::class, 'store'])->name('requests.store');
            Route::get('requests/{purchaseRequest}', [PurchaseRequestController::class, 'show'])->name('requests.show');
            Route::get('requests/{purchaseRequest}/print', [PurchaseRequestController::class, 'print'])->name('requests.print');
            Route::get('requests/{purchaseRequest}/trail', [PurchaseRequestController::class, 'trailModal'])->name('requests.trail');
            Route::get('requests/{purchaseRequest}/ppmp', [PurchaseRequestController::class, 'ppmpModal'])->name('requests.ppmp');
            Route::get('requests/{purchaseRequest}/rfq', [PurchaseRequestController::class, 'rfqModal'])->name('requests.rfq');
            // From the status trail: read-only, for anyone who can view the request
            Route::get('requests/{purchaseRequest}/rfqs/{rfq}', [PurchaseRequestController::class, 'rfqView'])->name('requests.rfq-view');
            Route::get('requests/{purchaseRequest}/aoqs/{aoq}', [PurchaseRequestController::class, 'aoqView'])->name('requests.aoq-view');
            Route::post('requests/{purchaseRequest}/header', [PurchaseRequestController::class, 'header'])->name('requests.header');
            Route::post('requests/{purchaseRequest}/signatories', [PurchaseRequestController::class, 'signatories'])->name('requests.signatories');
            Route::get('requests/{purchaseRequest}/lines/entry', [PurchaseRequestController::class, 'lineEntry'])->name('requests.lines.entry');
            Route::post('requests/{purchaseRequest}/lines/store', [PurchaseRequestController::class, 'lineStore'])->name('requests.lines.store');
            Route::delete('requests/{purchaseRequest}/lines/destroy', [PurchaseRequestController::class, 'lineDestroy'])->name('requests.lines.destroy');
            Route::post('requests/{purchaseRequest}/submit', [PurchaseRequestController::class, 'submit'])->name('requests.submit');
            Route::post('requests/{purchaseRequest}/revise', [PurchaseRequestController::class, 'revise'])->name('requests.revise');
            Route::post('requests/{purchaseRequest}/cancel', [PurchaseRequestController::class, 'cancel'])->name('requests.cancel');
            Route::delete('requests/{purchaseRequest}', [PurchaseRequestController::class, 'destroy'])->name('requests.destroy');
        });

        // Signatories & BAC of each region (HOPE, BAC, Secretariat); also open to the BAC Secretariat (APP)
        // The budget office too, for the Corporate Operating Budget signatories (regions view only)
        Route::middleware('perm:manage officials|menu.app-manage|manage budget')->group(function () {
            Route::get('officials', [OfficialsController::class, 'index'])->name('officials.index');
            Route::post('officials', [OfficialsController::class, 'update'])->name('officials.update');
            Route::post('officials/cob', [OfficialsController::class, 'updateCob'])->name('officials.cob');
        });

        // Requests for Quotation from submitted PRs / JRs; {rfq} is the uuid
        Route::middleware('perm:manage rfq')->group(function () {
            Route::get('rfqs', [RfqController::class, 'index'])->name('rfqs.index');
            Route::post('rfqs/store', [RfqController::class, 'store'])->name('rfqs.store');
            Route::get('rfqs/{rfq}', [RfqController::class, 'show'])->name('rfqs.show');
            Route::get('rfqs/{rfq}/print', [RfqController::class, 'print'])->name('rfqs.print');
            Route::get('rfqs/{rfq}/requests/{purchaseRequest}', [RfqController::class, 'request'])->name('rfqs.request');
            Route::post('rfqs/{rfq}/requests/{purchaseRequest}/return', [RfqController::class, 'returnRequest'])->name('rfqs.return-request');
            Route::post('rfq-requests/{purchaseRequest}/return', [RfqController::class, 'returnToOffice'])->name('rfqs.return-to-office');
            Route::post('rfqs/{rfq}/header', [RfqController::class, 'header'])->name('rfqs.header');
            Route::get('rfqs/{rfq}/picker', [RfqController::class, 'picker'])->name('rfqs.picker');
            Route::post('rfqs/{rfq}/lines', [RfqController::class, 'addLines'])->name('rfqs.lines.store');
            Route::delete('rfqs/{rfq}/lines', [RfqController::class, 'removeLine'])->name('rfqs.lines.destroy');
            Route::post('rfqs/{rfq}/issue', [RfqController::class, 'issue'])->name('rfqs.issue');
            Route::post('rfqs/{rfq}/cancel', [RfqController::class, 'cancel'])->name('rfqs.cancel');
            Route::delete('rfqs/{rfq}', [RfqController::class, 'destroy'])->name('rfqs.destroy');
        });

        // PR Receiving: the BAC receives each submitted PR / JR's hard copy before it goes on an RFQ or a bidding
        Route::middleware('perm:receive requests')->group(function () {
            Route::get('receiving', [PrReceivingController::class, 'index'])->name('receiving.index');
            Route::get('receiving/{purchaseRequest}', [PrReceivingController::class, 'request'])->name('receiving.request');
            Route::post('receiving/{purchaseRequest}/receive', [PrReceivingController::class, 'receive'])->name('receiving.receive');
            Route::post('receiving/{purchaseRequest}/return', [PrReceivingController::class, 'returnToOffice'])->name('receiving.return');
        });

        // Competitive (public) bidding of Competitive Bidding PR / JR lines, in lots; {bidding} is the uuid
        Route::middleware('perm:manage bidding')->group(function () {
            Route::get('biddings', [BiddingController::class, 'index'])->name('biddings.index');
            Route::post('biddings/store', [BiddingController::class, 'store'])->name('biddings.store');
            Route::get('biddings/{bidding}', [BiddingController::class, 'show'])->name('biddings.show');
            Route::post('biddings/{bidding}/title', [BiddingController::class, 'title'])->name('biddings.title');
            Route::get('biddings/{bidding}/picker', [BiddingController::class, 'picker'])->name('biddings.picker');
            Route::post('biddings/{bidding}/lines', [BiddingController::class, 'addLines'])->name('biddings.lines.store');
            Route::post('biddings/{bidding}/lines/move', [BiddingController::class, 'moveLine'])->name('biddings.lines.move');
            Route::delete('biddings/{bidding}/lines', [BiddingController::class, 'removeLine'])->name('biddings.lines.destroy');
            Route::post('biddings/{bidding}/lots', [BiddingController::class, 'saveLot'])->name('biddings.lots.store');
            Route::delete('biddings/{bidding}/lots', [BiddingController::class, 'deleteLot'])->name('biddings.lots.destroy');
            Route::get('biddings/{bidding}/steps/{step}', [BiddingController::class, 'stepEntry'])->name('biddings.steps.entry');
            Route::post('biddings/{bidding}/steps/{step}', [BiddingController::class, 'recordStep'])->name('biddings.steps.store');
            Route::post('biddings/{bidding}/cancel', [BiddingController::class, 'cancel'])->name('biddings.cancel');
        });

        // Abstract of Quotations of an issued RFQ; {aoq} is the uuid
        Route::middleware('perm:manage aoq')->group(function () {
            Route::get('aoqs', [AoqController::class, 'index'])->name('aoqs.index');
            Route::post('rfqs/{rfq}/aoq', [AoqController::class, 'start'])->name('aoqs.start');
            Route::get('aoqs/{aoq}', [AoqController::class, 'show'])->name('aoqs.show');
            Route::get('aoqs/{aoq}/print', [AoqController::class, 'print'])->name('aoqs.print');
            Route::post('aoqs/{aoq}/header', [AoqController::class, 'header'])->name('aoqs.header');
            Route::get('aoqs/{aoq}/supplier', [AoqController::class, 'supplierEntry'])->name('aoqs.suppliers.entry');
            Route::post('aoqs/{aoq}/suppliers', [AoqController::class, 'supplierStore'])->name('aoqs.suppliers.store');
            Route::delete('aoqs/{aoq}/suppliers', [AoqController::class, 'supplierDestroy'])->name('aoqs.suppliers.destroy');
            Route::post('aoqs/{aoq}/twg', [AoqController::class, 'sendToTwg'])->name('aoqs.twg');
            Route::post('aoqs/{aoq}/award', [AoqController::class, 'award'])->name('aoqs.award');
            Route::post('aoqs/{aoq}/reopen', [AoqController::class, 'reopen'])->name('aoqs.reopen');
            Route::delete('aoqs/{aoq}', [AoqController::class, 'destroy'])->name('aoqs.destroy');
        });

        // The suppliers' PDFs and the RFQ's details: the BAC and the TWG member assigned to the AOQ
        Route::middleware('perm:manage aoq|evaluate aoq')->group(function () {
            Route::get('aoqs/{aoq}/rfq', [AoqController::class, 'rfq'])->name('aoqs.rfq');
            Route::get('aoqs/{aoq}/attachments/{type}/{id}', [AoqController::class, 'attachment'])
                ->whereIn('type', ['supplier', 'quote'])->whereNumber('id')->name('aoqs.attachment');
        });

        // TWG evaluation of the AOQs assigned to the user
        Route::middleware('perm:evaluate aoq')->group(function () {
            Route::get('twg', [TwgController::class, 'index'])->name('twg.index');
            Route::get('twg/{aoq}', [TwgController::class, 'show'])->name('twg.show');
            Route::post('twg/{aoq}/save', [TwgController::class, 'save'])->name('twg.save');
            Route::post('twg/{aoq}/complete', [TwgController::class, 'complete'])->name('twg.complete');
            Route::post('twg/{aoq}/return', [TwgController::class, 'return'])->name('twg.return');
        });

        Route::middleware('perm:manage ppmp')->group(function () {
            Route::get('ppmp', [PpmpController::class, 'index'])->name('ppmp.index');
            Route::get('ppmp/entry', [PpmpController::class, 'entry'])->name('ppmp.entry');
            Route::post('ppmp/store', [PpmpController::class, 'store'])->name('ppmp.store');

            // Details page and its actions ({ppmp} is the PPMP's uuid)
            Route::get('ppmp/{ppmp}', [PpmpController::class, 'show'])->name('ppmp.show');
            Route::get('ppmp/{ppmp}/print', [PpmpController::class, 'print'])->name('ppmp.print');
            Route::get('ppmp/{ppmp}/items/entry', [PpmpController::class, 'itemEntry'])->name('ppmp.items.entry');
            Route::post('ppmp/{ppmp}/items/store', [PpmpController::class, 'itemStore'])->name('ppmp.items.store');
            Route::delete('ppmp/{ppmp}/items/destroy', [PpmpController::class, 'itemDestroy'])->name('ppmp.items.destroy');
            Route::get('ppmp/{ppmp}/items/{item}/market-scoping', [PpmpController::class, 'marketScopingPrint'])->name('ppmp.items.market-scoping');
            Route::get('ppmp/{ppmp}/items/{item}/market-scoping/edit', [PpmpController::class, 'marketScopingEntry'])->name('ppmp.items.market-scoping.entry');
            Route::post('ppmp/{ppmp}/items/{item}/market-scoping', [PpmpController::class, 'marketScopingStore'])->name('ppmp.items.market-scoping.store');
            Route::get('ppmp/{ppmp}/market-scoping', [PpmpController::class, 'marketScopingPrintAll'])->name('ppmp.market-scoping');
            Route::get('ppmp/{ppmp}/items/{item}/distribution', [PpmpController::class, 'distributionEntry'])->name('ppmp.items.distribution');
            Route::post('ppmp/{ppmp}/items/{item}/distribution', [PpmpController::class, 'distributionStore'])->name('ppmp.items.distribution.store');
            Route::get('ppmp/{ppmp}/attachments/{attachment}', [PpmpController::class, 'attachmentDownload'])->name('ppmp.attachments.show');
            Route::delete('ppmp/{ppmp}/attachments/destroy', [PpmpController::class, 'attachmentDestroy'])->name('ppmp.attachments.destroy');
            Route::get('ppmp/{ppmp}/paps/entry', [PpmpController::class, 'papEntry'])->name('ppmp.paps.entry');
            Route::post('ppmp/{ppmp}/paps/store', [PpmpController::class, 'papStore'])->name('ppmp.paps.store');
            Route::delete('ppmp/{ppmp}/paps/destroy', [PpmpController::class, 'papDestroy'])->name('ppmp.paps.destroy');
            Route::get('ppmp/{ppmp}/rebudget', [PpmpController::class, 'rebudgetEntry'])->name('ppmp.rebudget.entry');
            Route::post('ppmp/{ppmp}/rebudget', [PpmpController::class, 'rebudgetStore'])->name('ppmp.rebudget.store');
            Route::post('ppmp/{ppmp}/submit', [PpmpController::class, 'submit'])->name('ppmp.submit');
            Route::post('ppmp/{ppmp}/return', [PpmpController::class, 'returnToOffice'])->name('ppmp.return');
            Route::post('ppmp/{ppmp}/amend', [PpmpController::class, 'amend'])->name('ppmp.amend');
            Route::post('ppmp/{ppmp}/signatories', [PpmpController::class, 'signatories'])->name('ppmp.signatories');

            Route::delete('ppmp/destroy', [PpmpController::class, 'destroy'])
                ->name('ppmp.destroy')->middleware('perm:menu.ppmp-destroy');
        });

        // Division PPMP: sections combined, approved by the division head -> PPMP No. 1, 2, 3...
        // Its page follows its own menu permission (and User Access override)
        Route::middleware('perm:menu.division-ppmp')->group(function () {
            Route::get('division-ppmp', [DivisionPpmpController::class, 'index'])->name('division-ppmp.index');
            Route::post('division-ppmp/approve', [DivisionPpmpController::class, 'approve'])->name('division-ppmp.approve');
            Route::get('division-ppmp/preview/{office}', [DivisionPpmpController::class, 'preview'])->name('division-ppmp.preview');
            Route::post('division-ppmp/{divisionPpmp}/signatories', [DivisionPpmpController::class, 'signatories'])->name('division-ppmp.signatories');
        });

        // A numbered Division PPMP can also be viewed from the section PPMP it includes; who may see it is the controller's
        Route::middleware('perm:manage ppmp|menu.division-ppmp')->group(function () {
            Route::get('division-ppmp/{divisionPpmp}', [DivisionPpmpController::class, 'show'])->name('division-ppmp.show');
            Route::get('division-ppmp/{divisionPpmp}/print', [DivisionPpmpController::class, 'print'])->name('division-ppmp.print');
            Route::get('division-ppmp/{divisionPpmp}/details', [DivisionPpmpController::class, 'details'])->name('division-ppmp.details');
        });

    });