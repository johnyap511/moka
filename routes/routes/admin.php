<?php

// Dashboard Page
Route::get('/dashboard', 'Admin\HomeController@index');
Route::get('/view/calendar', 'Admin\HomeController@view_calendar');

// Cities
Route::resource('/users', 'Admin\UserController');
Route::get('/user/admin', 'Admin\UserController@userListAdmin');
Route::post('/user/admindata', 'Admin\UserController@admin_Ajex');
Route::post('/user/export/{type}', 'Admin\UserController@exportUsers');
Route::get('/user/verify', 'Admin\UserController@userVerify');
Route::post('/user/verify', 'Admin\UserController@userVerifyStore');

Route::resource('/owners', 'Admin\OwnerController');
Route::get('/owners/{id}/listing', 'Admin\OwnerController@ownerListing');
Route::get('/owners/{id}/listing/create', 'Admin\OwnerController@ownerAddListing');
Route::get('/owners/{id}/listing/{listingId}/edit', 'Admin\OwnerController@ownerListingEdit');
Route::resource('/admin', 'Admin\AdminController');
Route::post('/admin/{id}/send-reset', 'Admin\AdminController@sendReset')->name('admin.users.sendreset');
Route::post('/admin/{id}/toggle', 'Admin\AdminController@toggle')->name('admin.users.toggle');
Route::post('/admin/{id}/archive', 'Admin\AdminController@archive')->name('admin.users.archive');
Route::post('/admin/{id}/restore', 'Admin\AdminController@restore')->name('admin.users.restore');

// Listing
Route::post('/listing/archive', 'Admin\ListingController@setArchived')->name('admin.listing.archive');
Route::post('/listing/{id}/status', 'Admin\ListingController@toggleStatus')->name('admin.listing.status');
Route::resource('/listing', 'Admin\ListingController')->names('admin.listing');
Route::get('/listing/excel/export', 'Admin\ListingController@exportExcel');
Route::post('/listing/report/{id}', 'Admin\ListingController@reportExport');
Route::post('/listings/reports/{id}', 'Admin\ListingController@reportExports');
Route::post('/listing/update/reports', 'Admin\ListingController@reportImports');
Route::post('/listing/generate/ezee', 'Admin\ListingController@generateEzeeToken');

// Report
Route::get('/listing/chart/report', 'Admin\ListingController@report');
// Unit report: the owner dashboard (revenue, occupancy, sources) for any unit, picked from a dropdown (back on the menu 12 Oct 2026).
Route::get('/unit-report', 'Admin\UnitReportController@index')->name('admin.unit-report');
Route::get('/portfolio', 'Admin\PortfolioController@index')->name('admin.portfolio');
Route::get('/units-to-push', 'Admin\UnitsToPushController@index')->name('admin.units-to-push');
Route::get('/revenue-desk', fn () => redirect('/admin/units-to-push'));
Route::get('/revenue-desk/demand', 'Admin\RevenueDeskController@demand')->name('admin.revenue.demand');
Route::get('/revenue-desk/ahead', 'Admin\RevenueDeskController@ahead')->name('admin.revenue.ahead');
Route::get('/revenue-desk/buildings', 'Admin\RevenueDeskController@buildings')->name('admin.revenue.buildings');
Route::get('/revenue-desk/market', 'Admin\MarketController@index')->name('admin.revenue.market');
Route::post('/revenue-desk/market/competitor', 'Admin\MarketController@storeCompetitor');
Route::post('/revenue-desk/market/competitor/{id}/remove', 'Admin\MarketController@removeCompetitor');
Route::post('/revenue-desk/market/rates', 'Admin\MarketController@storeRates');
//Details
Route::get('/listing/{listingId}/details', 'Admin\ListingController@listingDetails');
Route::post('/listing/{listingId}/details', 'Admin\ListingController@listingDetailsStore');

// Calendar
Route::get('/listing/{id}/calendar', 'Admin\CalendarController@index');
Route::get('/calendar', 'Admin\CalendarController@allBooks');
Route::post('/calendar/export', 'Admin\CalendarController@export');

// Price
Route::get('/listing/{id}/price', 'Admin\ListingController@pricing');
Route::post('/listing/{id}/price', 'Admin\ListingController@pricingStore');

// Book
Route::get('/listing/{id}/book', 'Admin\BookController@create');
Route::post('/listing/{id}/book', 'Admin\BookController@store');

Route::get('/ezee/booking', 'Admin\BookController@ezeeBookings');
Route::get('/ezee/bookings-by-property', 'Admin\BookController@ezeeBookingsByProperty')->name('admin.ezee.bookings-by-property');

//Segregate assigned and unassigned
Route::get('/ezee/assigned_booking', 'Admin\BookController@ezeeBookingsAssigned');
Route::get('/ezee/unassigned_booking', 'Admin\BookController@ezeeBookingsUnAssigned');
// EZEE Booking routes
Route::get('/ezee/booking/{id}/edit', 'Admin\EzeeBookingController@edit')->name('admin.ezee.booking.edit');
Route::put('/ezee/booking/{id}', 'Admin\EzeeBookingController@update')->name('admin.ezee.booking.update');

Route::get('ezee/booking_report', 'Admin\BookController@ezeeBookingsReports');
Route::view('/ground-rules', 'admin.ground_rules')->name('admin.ground-rules');
Route::get('/settings/mail', 'Admin\MailSettingsController@edit');
Route::post('/settings/mail', 'Admin\MailSettingsController@update');
Route::post('/settings/mail/test', 'Admin\MailSettingsController@test');
Route::get('/ezee/revenue-export', 'Admin\EzeeRevenueExportController@index')->name('admin.ezee.revenue-export');
Route::post('/ezee/revenue-export', 'Admin\EzeeRevenueExportController@download')->name('admin.ezee.revenue-export.download');
Route::get('ezee/upload_bookings', 'Admin\BookController@uploadBookings'); 
Route::post('ezee/upload_bookings_data', 'Admin\BookController@uploadBookingData');
Route::get('ezee/booking_by_date/{date}', 'Admin\BookController@ezeeBookingsDate');
Route::post('/ezee/booking/{bookId}', 'Admin\BookController@ezeeBookingStore');
Route::post('/ezee/bookingEdit/{bookId}', 'Admin\BookController@ezeeBookingStoreEdit')->name('admin.ezee.booking.store.edit');
Route::delete('/ezee/booking/{bookId}', 'Admin\BookController@ezeeBookingDelete');
Route::post('/ezee/bookings/remove-duplicates', 'Admin\BookController@ezeeRemoveDuplicates')->name('admin.ezee.remove-duplicates');

// EZEE Room Mapping & Auto-Assignment
Route::get('/ezee/room-mapping', 'Admin\EzeeRoomMappingController@index')->name('admin.ezee.room-mapping');
Route::post('/ezee/room-mapping/save', 'Admin\EzeeRoomMappingController@saveAll')->name('admin.ezee.room-mapping.save');
Route::post('/ezee/room-mapping/auto-assign', 'Admin\EzeeRoomMappingController@autoAssign')->name('admin.ezee.auto-assign');
Route::post('/ezee/room-mapping/archive', 'Admin\EzeeRoomMappingController@setArchived')->name('admin.ezee.room-mapping.archive');
Route::post('/ezee/booking/{ezeeBookingId}/reassign', 'Admin\EzeeRoomMappingController@reassign')->name('admin.ezee.reassign');
Route::post('/ezee/booking/{ezeeBookingId}/assign-history', 'Admin\EzeeRoomMappingController@assignHistory')->name('admin.ezee.assign-history');
Route::post('/ezee/booking/{ezeeBookingId}/no-unit', 'Admin\EzeeRoomMappingController@noUnit')->name('admin.ezee.no-unit');
Route::post('/ezee/booking/{ezeeBookingId}/restore', 'Admin\EzeeRoomMappingController@restore')->name('admin.ezee.restore');
Route::post('/ezee/booking/{ezeeBookingId}/accept-dates', 'Admin\EzeeRoomMappingController@acceptDates')->name('admin.ezee.accept-dates');
Route::post('/ezee/booking/{ezeeBookingId}/accept-amounts', 'Admin\EzeeRoomMappingController@acceptAmounts')->name('admin.ezee.accept-amounts');
// Split divides one stay across two units; reassign moves a whole booking.
Route::post('/booking/{bookingId}/split', 'Admin\EzeeRoomMappingController@split')->name('admin.booking.split');
Route::post('/booking/{bookingId}/reassign', 'Admin\EzeeRoomMappingController@reassignBooking')->name('admin.booking.reassign');
Route::post('/booking/{bookingId}/cancel', 'Admin\EzeeRoomMappingController@cancelBooking')->name('admin.booking.cancel');
Route::post('/booking/{bookingId}/swap', 'Admin\EzeeRoomMappingController@swapUnits')->name('admin.booking.swap');
Route::post('/ezee/booking/{ezeeBookingId}/voided', 'Admin\EzeeRoomMappingController@voidedInEzee')->name('admin.ezee.voided');
Route::post('/ezee/review/{logId}/duplicate', 'Admin\EzeeRoomMappingController@markDuplicate')->name('admin.ezee.duplicate');
Route::get('/ezee/assignment-log', 'Admin\EzeeRoomMappingController@auditLog')->name('admin.ezee.assignment-log');
Route::post('/ezee/assignment-log/{log}/resolve', 'Admin\EzeeRoomMappingController@resolveConflict')->name('admin.ezee.assignment-log.resolve');

// Images
Route::get('/listing/{id}/images', 'Admin\ListingImagesController@show');
Route::post('/listing/{id}/images', 'Admin\ListingImagesController@store');
Route::delete('/listing/{id}/images/{imageId}', 'Admin\ListingImagesController@destroy');
Route::get('/listing/{id}/video', 'Admin\ListingImagesController@videoShow');
Route::post('/listing/{id}/video', 'Admin\ListingImagesController@videoStore');

// Booking
Route::resource('/book', 'Admin\BookingController');
Route::post('/booking/excel/import', 'Admin\BookingController@importExcel');
Route::get('/booking/excel/export', 'Admin\BookingController@exportExcel');
Route::get('/booking/excel/template', 'Admin\BookingController@downloadBookingTemplate');

Route::post('/booking/excel/export_range', 'Admin\BookingController@exportExcelRange');
Route::post('/booking/historical/api', 'Admin\BookController@history_api');
Route::get('/booking/histroy/api', 'Admin\BookController@history');

// Group
Route::resource('/group', 'Admin\GroupController');

// Payment
Route::get('/payment/upcoming', 'Admin\PaymentController@upcoming');
Route::post('/payment/update/{reportId}', 'Admin\PaymentController@paymentUpdate');
Route::post('/payment/price/{reportId}', 'Admin\PaymentController@priceUpdate');
Route::get('/payment/past', 'Admin\PaymentController@past');

// Subscribe List
Route::get('/subscribe', 'Admin\HomeController@subscribeList');

// Setting
Route::get('/setting/admin-roles', 'Admin\AdminRoleController@index')->name('admin.roles.index');
Route::get('/setting/estimate', 'Admin\SettingController@estimate');
Route::post('/setting/estimate/{id}/follow-up', 'Admin\SettingController@estimateFollowUp');
Route::post('/setting/estimate/{id}/outcome', 'Admin\SettingController@estimateOutcome')->where('id', '[0-9]+');
Route::delete('/setting/estimate/{id}', 'Admin\SettingController@estimateDestroy');
// Sales > Contact messages: the website contact form, beside the owner estimate requests (Sam, 27 Nov 2026)
Route::get('/sales/messages', 'Admin\ContactMessageController@index');
Route::post('/sales/messages/{id}/follow-up', 'Admin\ContactMessageController@followUp')->where('id', '[0-9]+');
Route::delete('/sales/messages/{id}', 'Admin\ContactMessageController@destroy')->where('id', '[0-9]+');
// Sales > Newsletter lists: the two lists that may go into the email service (Sam, 27 Nov 2026)
Route::get('/sales/lists', 'Admin\NewsletterListController@index');
Route::get('/sales/lists/owners', 'Admin\NewsletterListController@ownersExport');
Route::get('/sales/lists/guests', 'Admin\NewsletterListController@guestsExport');
// Sales > New units: the signed-to-live record of each new unit (Sam, 4 Dec 2026)
Route::get('/sales/new-units', 'Admin\NewUnitsController@index');
Route::post('/sales/new-units', 'Admin\NewUnitsController@store');
Route::post('/sales/new-units/{id}', 'Admin\NewUnitsController@update')->where('id', '[0-9]+');
Route::post('/sales/new-units/{id}/recount', 'Admin\NewUnitsController@recount')->where('id', '[0-9]+');
Route::post('/sales/new-units/{id}/dismiss', 'Admin\NewUnitsController@dismiss')->where('id', '[0-9]+');
Route::get('/careers', 'Admin\JobApplicationController@index');
Route::get('/careers/{id}/cv', 'Admin\JobApplicationController@cv')->where('id', '[0-9]+');
Route::get('/setting/logs', 'Admin\SettingController@logs');
Route::resource('/setting/zone', 'Admin\ZoneController');
Route::get('/listing/{listingId}/zone', 'Admin\ZoneController@listingZone');
Route::post('/listing/{listingId}/zone', 'Admin\ZoneController@listingZoneStore');
Route::resource('/setting/amenities', 'Admin\AmenitiesController');
Route::get('/listing/{listingId}/amenities', 'Admin\AmenitiesController@listingAmenities');
Route::post('/listing/{listingId}/amenities', 'Admin\AmenitiesController@listingAmenitiesStore');

// Approval Task
Route::get('/approval/review', 'Admin\ApprovalReviewController@index');
Route::get('/approval/review/{id}/edit', 'Admin\ApprovalReviewController@edit');
Route::put('/approval/review/{id}', 'Admin\ApprovalReviewController@update');

// EZEE Group
Route::get('/ezee/group', 'Admin\EZEEGroupController@groupList');
Route::get('/ezee/group/create', 'Admin\EZEEGroupController@create');
Route::post('/ezee/group', 'Admin\EZEEGroupController@store');
Route::get('/ezee/group/listing/{groupId}', 'Admin\EZEEGroupController@addListing');
Route::post('/ezee/group/listing/{groupId}', 'Admin\EZEEGroupController@addListingStore');
Route::delete('/ezee/group/listing/{groupId}', 'Admin\EZEEGroupController@listingDestroy');

// announcement
Route::post('/create/announcement', 'Admin\OwnerController@announcementCreate');
Route::post('/listing/utility/template', 'Admin\ListingController@downloadTemplate');

// approval utiulity
Route::post('/import/approval', 'Admin\ListingController@importApproval');
Route::post('/import/pdf/approval', 'Admin\ListingController@sendPdf');
Route::post('/send/approval', 'Admin\ListingController@sendApproval');
Route::delete('/utility/{id}', 'Admin\ListingController@destroyUtility')->name('destroyUtility');
Route::post('/utility/edit/{id}', 'Admin\ListingController@editUtility');
Route::put('/utility/update/{id}', 'Admin\ListingController@updateUtility')->name('admin.utility.update');
Route::post('/utility/store', 'Admin\ListingController@storeUtility')->name('utility.store');
Route::match(['get', 'post'], '/approval/month_wise', 'Admin\ListingController@approval_new')->name('approval.month');

// filemanager
// routes/web.php में निम्न routes add करें:

// File Manager Routes
Route::get('/filemanager', 'Admin\FileManagerController@index')->name('filemanager.index');
Route::get('/filemanager/active', 'Admin\FileManagerController@showActiveFiles')->name('get.active.excel.files');
Route::post('/filemanager/organize', 'Admin\FileManagerController@organizeFiles')->name('filemanager.organize');

// Existing filemanager routes को update करें:
Route::group(['prefix' => 'laravel-filemanager', 'middleware' => ['web', 'auth']], function () {
    \UniSharp\LaravelFilemanager\Lfm::routes();
});

// Owner reports: monthly landlord-payout pack via the private report service (6 Oct 2026)
Route::get('/owner-reports', 'Admin\OwnerReportController@index')->name('admin.reports.index');
Route::post('/owner-reports', 'Admin\OwnerReportController@store')->name('admin.reports.store');
Route::get('/owner-reports/{run}', 'Admin\OwnerReportController@show')->name('admin.reports.show');
Route::post('/owner-reports/{run}/generate', 'Admin\OwnerReportController@generate')->name('admin.reports.generate');
Route::get('/owner-reports/{run}/status', 'Admin\OwnerReportController@status')->name('admin.reports.status');
Route::get('/owner-reports/{run}/download', 'Admin\OwnerReportController@download')->name('admin.reports.download');
Route::get('/owner-reports/{run}/input/{which}', 'Admin\OwnerReportController@input')->name('admin.reports.input');
Route::post('/owner-reports/{run}/delete', 'Admin\OwnerReportController@destroy')->name('admin.reports.destroy');

// Deposit refunds: guest requests, Finance marks paid, guest feedback KPI (11 Oct 2026)
Route::get('/refunds', 'Admin\RefundController@index')->name('admin.refunds.index');
Route::post('/refunds/link', 'Admin\RefundController@newLink')->name('admin.refunds.link');
Route::get('/refunds/export', 'Admin\RefundController@export')->name('admin.refunds.export');
Route::get('/refunds/contacts', 'Admin\RefundController@contacts')->name('admin.refunds.contacts');
Route::post('/refunds/{refund}/paid', 'Admin\RefundController@paid')->name('admin.refunds.paid');
Route::post('/refunds/bulk-paid', 'Admin\RefundController@bulkPaid')->name('admin.refunds.bulk-paid');
Route::post('/refunds/bulk', 'Admin\RefundController@bulk')->name('admin.refunds.bulk');
Route::post('/refunds/{refund}/reject', 'Admin\RefundController@reject')->name('admin.refunds.reject');
Route::post('/refunds/{refund}/reopen', 'Admin\RefundController@reopen')->name('admin.refunds.reopen');
Route::post('/refunds/{refund}/attach', 'Admin\RefundController@attach')->name('admin.refunds.attach');
Route::post('/refunds/{refund}/split', 'Admin\RefundController@split')->name('admin.refunds.split');
Route::post('/refunds/{refund}/deduct', 'Admin\RefundController@deduct')->name('admin.refunds.deduct');
Route::post('/refunds/{refund}/received', 'Admin\RefundController@received')->name('admin.refunds.received');
Route::get('/refunds/{refund}/qr', 'Admin\RefundController@qr')->name('admin.refunds.qr');

// Loyalty cards, test version: 5 direct nights, then 1 free night that MOKA pays for (29 Nov 2026)
Route::get('/loyalty', 'Admin\LoyaltyController@index');
Route::post('/loyalty/switch', 'Admin\LoyaltyController@turn');
Route::post('/loyalty/cards', 'Admin\LoyaltyController@store');
Route::get('/loyalty/cards/{card}', 'Admin\LoyaltyController@show')->where('card', '[0-9]+');
Route::post('/loyalty/cards/{card}/copied', 'Admin\LoyaltyController@copied')->where('card', '[0-9]+');
Route::post('/loyalty/cards/{card}/recount', 'Admin\LoyaltyController@recount')->where('card', '[0-9]+');
Route::post('/loyalty/cards/{card}/stays', 'Admin\LoyaltyController@addStay')->where('card', '[0-9]+');
Route::post('/loyalty/cards/{card}/stays/{stamp}/remove', 'Admin\LoyaltyController@removeStay')->where(['card' => '[0-9]+', 'stamp' => '[0-9]+']);
Route::post('/loyalty/cards/{card}/redeem', 'Admin\LoyaltyController@redeem')->where('card', '[0-9]+');
Route::post('/loyalty/cards/{card}/undo', 'Admin\LoyaltyController@undo')->where('card', '[0-9]+');
Route::post('/loyalty/cards/{card}/close', 'Admin\LoyaltyController@close')->where('card', '[0-9]+');
Route::get('/loyalty/test', 'Admin\LoyaltyController@test');
Route::post('/loyalty/test/draw', 'Admin\LoyaltyController@draw');
Route::get('/loyalty/free-nights', 'Admin\LoyaltyController@free');
Route::get('/loyalty/free-nights/export', 'Admin\LoyaltyController@export');
Route::post('/loyalty/free-nights/{reward}/recorded', 'Admin\LoyaltyController@recorded')->where('reward', '[0-9]+');

// Sales commission from eZee's Transaction Detail Report (29 Sep 2026)
Route::get('/sales-commission', 'Admin\SalesCommissionController@index')->name('admin.sales.index');
Route::post('/sales-commission/upload', 'Admin\SalesCommissionController@upload')->name('admin.sales.upload');
Route::post('/sales-commission/person', 'Admin\SalesCommissionController@mapPerson')->name('admin.sales.person');
Route::post('/sales-commission/person/add', 'Admin\SalesCommissionController@addPerson')->name('admin.sales.person.add');
Route::post('/sales-commission/person/refresh', 'Admin\SalesCommissionController@refreshPersons')->name('admin.sales.person.refresh');
Route::post('/sales-commission/kpi', 'Admin\SalesCommissionController@saveKpi')->name('admin.sales.kpi');
Route::post('/sales-commission/kpi/unlock', 'Admin\SalesCommissionController@unlockKpi')->name('admin.sales.kpi.unlock');
Route::post('/sales-commission/approve', 'Admin\SalesCommissionController@approve')->name('admin.sales.approve');
Route::post('/sales-commission/unapprove', 'Admin\SalesCommissionController@unapprove')->name('admin.sales.unapprove');
Route::post('/sales-commission/adjustment', 'Admin\SalesCommissionController@addAdjustment')->name('admin.sales.adjustment');
Route::post('/sales-commission/adjustment/{id}/delete', 'Admin\SalesCommissionController@deleteAdjustment')->name('admin.sales.adjustment.delete');
Route::post('/sales-commission/payout', 'Admin\SalesCommissionController@addPayout')->name('admin.sales.payout');
Route::get('/sales-commission/export', 'Admin\SalesCommissionController@export')->name('admin.sales.export');
Route::get('/sales-commission/sop', 'Admin\SalesCommissionController@sop')->name('admin.sales.sop');
Route::post('/sales-commission/sop', 'Admin\SalesCommissionController@uploadSop')->name('admin.sales.sop.upload');
Route::post('/sales-commission/upload/{id}/delete', 'Admin\SalesCommissionController@deleteUpload')->name('admin.sales.upload.delete');

// Tenancy settlement statements: utility proration + deposit settlement, final PDF kept (15 Oct 2026)
Route::get('/tenancy-statements', 'Admin\TenancyStatementController@index')->name('admin.tenancy.index');
Route::get('/tenancy-statements/new', 'Admin\TenancyStatementController@create')->name('admin.tenancy.create');
Route::post('/tenancy-statements', 'Admin\TenancyStatementController@store')->name('admin.tenancy.store');
Route::get('/tenancy-statements/{statement}', 'Admin\TenancyStatementController@show')->name('admin.tenancy.show');
Route::get('/tenancy-statements/{statement}/pdf', 'Admin\TenancyStatementController@download')->name('admin.tenancy.pdf');
Route::post('/tenancy-statements/{statement}/pdf', 'Admin\TenancyStatementController@attachPdf')->name('admin.tenancy.attach-pdf');
Route::post('/tenancy-statements/{statement}/void', 'Admin\TenancyStatementController@void')->name('admin.tenancy.void');

// PMS check: eZee vs Homemoka differences, daily and month-end gate for owner reports (15 Oct 2026)
Route::get('/pms-check', 'Admin\PmsDifferenceController@index')->name('admin.pms.index');
// Rental tracker, stage 1: long-term tenancies and their month-by-month rent payments (4 Dec 2026)
Route::get('/rental-tracker', 'Admin\RentalTrackerController@index')->name('admin.rentals.index');
Route::get('/rental-tracker/new', 'Admin\RentalTrackerController@create')->name('admin.rentals.create');
Route::post('/rental-tracker', 'Admin\RentalTrackerController@store')->name('admin.rentals.store');
Route::post('/rental-tracker/payments/{payment}/void', 'Admin\RentalTrackerController@voidPayment')->whereNumber('payment')->name('admin.rentals.payments.void');
Route::get('/rental-tracker/{tenancy}', 'Admin\RentalTrackerController@show')->whereNumber('tenancy')->name('admin.rentals.show');
Route::get('/rental-tracker/{tenancy}/edit', 'Admin\RentalTrackerController@edit')->whereNumber('tenancy')->name('admin.rentals.edit');
Route::post('/rental-tracker/{tenancy}', 'Admin\RentalTrackerController@update')->whereNumber('tenancy')->name('admin.rentals.update');
Route::post('/rental-tracker/{tenancy}/pay', 'Admin\RentalTrackerController@pay')->whereNumber('tenancy')->name('admin.rentals.pay');
Route::post('/rental-tracker/{tenancy}/close', 'Admin\RentalTrackerController@close')->whereNumber('tenancy')->name('admin.rentals.close');
Route::post('/rental-tracker/{tenancy}/reopen', 'Admin\RentalTrackerController@reopen')->whereNumber('tenancy')->name('admin.rentals.reopen');

Route::post('/pms-check/run', 'Admin\PmsDifferenceController@run')->name('admin.pms.run');
Route::get('/pms-check/sheet', 'Admin\PmsDifferenceController@sheet')->name('admin.pms.sheet');
Route::get('/pms-check/sheet/export', 'Admin\PmsDifferenceController@sheetExport')->name('admin.pms.sheet.export');
Route::post('/pms-check/{difference}/resolve', 'Admin\PmsDifferenceController@resolve')->name('admin.pms.resolve');
Route::post('/pms-check/{difference}/reopen', 'Admin\PmsDifferenceController@reopen')->name('admin.pms.reopen');
