<?php

return [
    'sticker_sheet' => [
        'id' => env('GOOGLE_SHEET_ID', ''),
        'tab' => env('GOOGLE_SHEET_TAB', ''),
        'service_account_file' => env('GOOGLE_SERVICE_ACCOUNT_FILE', ''),
        'columns' => [
            'code' => env('SHEET_COL_CODE', 'Code'),
            'image' => env('SHEET_COL_IMAGE', 'Sticker image'),
            'quantity' => env('SHEET_COL_QUANTITY', 'Quantity'),
            'sold' => env('SHEET_COL_SOLD', 'Sold'),
            'remaining' => env('SHEET_COL_REMAINING', 'Remaining'),
            'status' => env('SHEET_COL_STATUS', 'Status'),
        ],
    ],
];
