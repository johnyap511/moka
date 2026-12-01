<?php



// Dashboard Page
Route::get('/dashboard', 'Owner\HomeController@index');
Route::get('/change_password', 'Owner\HomeController@change_password');
// Always the signed-in owner's own password. {id?} is only so a form left open from
// before 1 Dec 2026 still posts; the number is ignored. Five tries a minute.
Route::put('/update/change_password/{id?}', 'Owner\HomeController@update')->middleware('throttle:5,1');

// Listing
Route::resource('/listing', 'Owner\ListingController')->names('owner.listing');
Route::get('/performance', 'Owner\ListingController@performance');

// Calendar
Route::get('/listing/{id}/calendar', 'Owner\CalendarController@index');
Route::get('/calendar', 'Owner\CalendarController@allBooks');
Route::get('/listing/{id}/calendar', 'Owner\CalendarController@index');
Route::get('/book/{id}', 'Owner\CalendarController@show');
Route::post('/calendar/export', 'Owner\CalendarController@export');
// Report
Route::get('/listing/chart/report', 'Owner\ListingController@report');
// Excel Export
Route::get('/listing/excel/export', 'Owner\ListingController@exportExcel');

Route::get('/report/revenue', 'Owner\ReportController@revenue');
Route::get('/report/payment', 'Owner\ReportController@payment');