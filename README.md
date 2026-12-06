# Sparkle

A mobile first Laravel storefront for stickers, keyboards and gift sets. Customers check out without accounts; their cart uses the session and their profile is identified by a private, long lived cookie. Orders are saved in SQLite or the configured database and can be sent to the shop over WhatsApp.

## Local setup

```sh
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
npm install
npm run build
php artisan storage:link
php artisan serve
```

Create the first owner interactively with `php artisan sparkle:create-owner`. The email and password are entered at the prompt and are never stored in application configuration. Use `/owner/login` to sign in.

Configure the shop WhatsApp number, currency and optional logo under **Owner → Settings**. Products are managed on the owner dashboard. Uploaded images are stored on Laravel's public disk.

## Google Sheets setup

The sticker catalog can use Google Sheets as its source of truth. The integration is off until `GOOGLE_SHEET_ID` is set.

1. Create a Google Cloud project and enable the Google Sheets API.
2. Create a service account and download a JSON key.
3. Share the spreadsheet with the service account email as an Editor.
4. Keep the JSON key file outside this project directory.
5. Set these environment values:

   ```dotenv
   GOOGLE_SHEET_ID=your-spreadsheet-id
   GOOGLE_SHEET_TAB=Inventory
   GOOGLE_SERVICE_ACCOUNT_FILE=/absolute/path/outside/project/service-account.json
   ```

The sheet may have a title banner in row 1 and an instruction note in row 2. Put the column headers in row 3, with sticker data starting in row 4. Headers are matched by name without regard to case, spaces, underscores, or hyphens; Sparkle scans the first 15 rows, so the header row may move. The real sheet layout is `Code` (A), `Sticker image` (B), `Category` (C, ignored), a hidden column (D), `Quantity` (E), `Sold` (F), `Remaining` (G), and `Status` (H). Hidden columns are included in the sync. `Name` is optional and defaults to `Code`. Empty codes are skipped and the first duplicate code is used.

Configure the header names with `SHEET_COL_CODE`, `SHEET_COL_IMAGE`, `SHEET_COL_QUANTITY`, `SHEET_COL_SOLD`, `SHEET_COL_REMAINING`, and `SHEET_COL_STATUS`. Defaults are `Code`, `Sticker image`, `Quantity`, `Sold`, `Remaining`, and `Status`. Sparkle reads stock from `Remaining`; if that value is blank or non-numeric while `Quantity` is numeric, it computes Quantity minus Sold. A blank Quantity means the sticker is uncounted, appears out of stock, and cannot be ordered or pushed to Sold. Sparkle increments `Sold` when counted stickers are sold. It never writes `Quantity`, `Remaining`, `Status`, `Category`, or the image column. For the example layout, set `=E4-F4` in G4 for Remaining and `=IF(G4<=0,"Out of stock",IF(G4<=5,"Low in stock","In stock"))` in H4 for Status, then fill down. The website calculates its displayed status from the available stock and the low-stock threshold in Owner Settings.

Sticker image cells may contain an HTTPS image URL, an HTTPS Google Drive share URL, or `=IMAGE("https://...")`. Drive links are displayed through Google's thumbnail URL. Images are hotlinked and are not downloaded by Sparkle.

### Sticker photos stored by Sparkle

Pictures inserted directly into sheet cells are not exposed as URLs by the Sheets API. Owner → Products lets you upload, replace, or remove a website photo for each synced sticker; these photos take priority over any valid sheet image URL. The bulk uploader matches file names to sticker codes after ignoring punctuation and letter case, and sends at most 10 files per request. The Settings sync card shows how many active stickers still need photos.

You can also import the images embedded in a Google Sheets HTML ZIP export. In Google Sheets, choose **File → Download → Web page (.html, zipped)**, then run:

```sh
php artisan sparkle:import-sheet-images /path/to/export.zip
```

The command defaults to the `Inventory` tab. Select a different exported tab with `--sheet="Tab name"`. It finds the header row containing `Code` and `Sticker image`, then associates each image in that column with the code in the same row. Run `php artisan sparkle:sync-stickers` first if the sticker records have not been synced yet. The importer accepts real JPEG, PNG, GIF, and WebP image bytes, skips invalid or oversized files, and replaces existing website photos on repeat runs. If GD is available, GIFs are converted and oversized images are resized; without GD, oversized images are reported as failed.

Run the scheduler locally with `php artisan schedule:work`. In production, configure cron to run:

```cron
* * * * * cd /path/to/sparkle && php artisan schedule:run >> /dev/null 2>&1
```

For production, set `APP_DEBUG=false` and use HTTPS so customer identity cookies are Secure. Keep `.env` private and make regular database and upload backups.

## Tests

Feature tests use the in-memory SQLite database configured by PHPUnit:

```sh
php artisan test
```
