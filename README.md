# YoPrint CSV Upload System

A Laravel-based CSV upload and processing system for managing product data with queue-based background processing.

## Features

- **CSV File Upload** - Upload large CSV files with product data
- **Background Processing** - Queue-based processing for handling large datasets
- **Real-time Status Updates** - Track upload progress and status
- **Batch Processing** - Efficient batch insert/update operations (1000 rows per batch)
- **Error Handling** - Comprehensive error logging and reporting
- **Authentication** - Secure login system with Laravel Sanctum
- **Auto-detection** - Supports both comma and tab-delimited CSV files
- **UTF-8 Support** - Handles BOM and special characters

## Requirements

- PHP 8.1+
- MySQL 5.7+
- Composer
- Laravel 11.x

## Installation

1. **Clone the repository**
```bash
git clone <repository-url>
cd yoprintaafiq
```

2. **Install dependencies**
```bash
composer install
```

3. **Configure environment**
```bash
cp .env.example .env
php artisan key:generate
```

4. **Update `.env` file**
```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=your_database
DB_USERNAME=your_username
DB_PASSWORD=your_password

QUEUE_CONNECTION=database
```

5. **Run migrations**
```bash
php artisan migrate
```

6. **Create storage link**
```bash
php artisan storage:link
```

## Usage

### Start Queue Worker

The system requires a queue worker to process CSV uploads:

```bash
php artisan queue:work --tries=1 --timeout=3600
```

**Important:** Restart the queue worker after code changes:
```bash
php artisan queue:restart
```

### Start Development Server

```bash
php artisan serve
```

Access the application at `http://localhost:8000`

### CSV File Format

Required columns (case-insensitive):
- `UNIQUE_KEY` - Unique identifier for each product
- `PRODUCT_TITLE` - Product name
- `PRODUCT_DESCRIPTION` - Product description
- `STYLE#` - Style number
- `SANMAR_MAINFRAME_COLOR` - Color code
- `SIZE` - Product size
- `COLOR_NAME` - Color name
- `PIECE_PRICE` - Price per piece

**Example CSV:**
```csv
UNIQUE_KEY,PRODUCT_TITLE,PRODUCT_DESCRIPTION,STYLE#,SIZE,COLOR_NAME,SANMAR_MAINFRAME_COLOR,PIECE_PRICE
ABC123,T-Shirt,Cotton T-Shirt,TS001,M,Red,RED,15.99
```

### File Upload

1. Login to the system
2. Click "Choose File" and select your CSV
3. Click "Upload File"
4. Monitor the status in the uploads table

## Architecture

### Key Components

**Controllers:**
- `CsvUploadController` - Handles file upload and status endpoints

**Jobs:**
- `ProcessCsvUpload` - Background job for processing CSV files

**Models:**
- `CsvUpload` - Tracks upload status and metadata
- `Product` - Stores product data

**Resources:**
- `CsvUploadResource` - API response formatting

### Processing Flow

1. User uploads CSV file
2. File saved to `storage/app/uploads/`
3. Job dispatched to queue
4. CSV processed in batches of 1000 rows
5. Products inserted or updated based on `unique_key`
6. Status updated in real-time

### Storage Structure

```
storage/
├── app/
│   └── uploads/           # CSV files stored here
│       └── {timestamp}_{filename}.csv
└── logs/
    └── laravel.log        # Application logs
```

## Database Schema

### csv_uploads
- `id` - Primary key
- `filename` - Stored filename
- `original_filename` - Original upload filename
- `status` - pending|processing|completed|failed
- `total_rows` - Total rows in CSV
- `processed_rows` - Rows processed so far
- `error_message` - Error details if failed
- `created_at` / `updated_at`

### products
- `id` - Primary key
- `unique_key` - Unique product identifier (indexed)
- `product_title`
- `product_description`
- `style`
- `sanmar_mainframe_color`
- `size`
- `color_name`
- `piece_price`
- `created_at` / `updated_at`

## API Endpoints

### POST /upload
Upload CSV file
- **Auth:** Required
- **Body:** `multipart/form-data` with `csv_file`
- **Response:** `{ success: true, message: string, upload_id: number }`

### GET /status
Get upload status list
- **Auth:** Required
- **Response:** Array of upload records with status

## Troubleshooting

### Queue not processing
```bash
# Restart queue worker
php artisan queue:restart

# Check failed jobs
php artisan queue:failed

# Retry failed jobs
php artisan queue:retry all
```

### CSV upload fails
- Check file has required columns
- Ensure file is UTF-8 encoded
- Check `storage/logs/laravel.log` for errors
- Verify file size is under 100MB

### Database errors
```bash
# Clear cache
php artisan cache:clear
php artisan config:clear

# Re-run migrations
php artisan migrate:fresh
```

## Performance

- **Batch Size:** 1000 rows per transaction
- **Memory Management:** Garbage collection every 10,000 rows
- **Timeout:** 3600 seconds (1 hour) per job
- **Max File Size:** 100MB (configurable)

## Security

- CSRF protection on all forms
- Authentication required for all routes
- File validation (CSV/TXT only)
- SQL injection prevention via Eloquent ORM
- XSS protection via Blade templating

## License

This project is proprietary software for YoPrint.

## Support

For issues or questions, contact the development team.
