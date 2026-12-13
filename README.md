# LeafOK BBS

Chinese version: [README.zh_CN.md](README.zh_CN.md)

## Table of Contents
- [Program Overview](#program-overview)
- [Installation and Usage Instructions](#installation-and-usage-instructions)
  - [Prerequisites and Required Libraries](#1-prerequisites-and-required-libraries)
  - [Database Setup](#2-database-setup)
  - [Configuration](#3-configuration)
  - [Site Customization](#4-site-customization)
  - [Directory Permissions](#5-directory-permissions)
  - [Account Creation](#6-account-creation)
  - [Additional Database Setup](#7-database-setup-additional)
  - [Management and Background Jobs](#8-management-and-background-jobs)
- [Plugin and Theme Developer Guide](DEVELOP.md)
- [Docker Deployment](#docker-deployment)
  - [Quick Start](#quick-start)
  - [Build from Source](#build-from-source)
  - [Using Pre-built Images](#using-pre-built-images)
  - [Configuration for Docker](#configuration-for-docker)
  - [Persistent Data](#persistent-data)
- [Copyright Information](#copyright-information)
- [License](#license)

## Program Overview

**Development Language:** PHP (8.4) + MySQL (8.4)  
**Platform:** Linux / Windows  
**License:** Source code released under GNU GPL license  

**Features:**
- Web-based article browsing, posting, searching, and other basic functions
- Support for multiple categories and sections, each with discussion areas, digest areas, and featured areas
- Comprehensive moderator management support
- **Advanced Search Capabilities:**
  - Solr-powered full-text search with Chinese language support
- **Modern Architecture:**
  - Refactored Lightweight Markup Language (LML) renderer with improved performance
  - User timezone support for localized date/time display
  - Theme support for major features
- Optional Telnet access for login, article viewing, games, etc. (see [lbbs](https://github.com/leafok/lbbs) for details)
- Optional browser terminal at `/term/`, backed by the lbbs WebSocket listener

**Demo site:** https://fenglin.info/bbs/

## Installation and Usage Instructions

### 1. Prerequisites and Required Libraries
- **PHP 8.4+** and **MySQL 8.4+** installed
- Install Composer using your package manager (e.g., `apt`, `yum`)
- Run the following command in the project root directory:
```bash
composer install --prefer-dist --no-scripts --no-progress
```
- Install Node using your package manager (e.g., `apt`, `yum`)
- Run the following command in the project root directory:
```bash
npm install
```
- PHP must accept the attachment sizes: set `upload_max_filesize = 12M` and
  `post_max_size = 48M` in `php.ini` (for example `/etc/php/8.4/fpm/php.ini`) and reload
  php-fpm. These match the defaults `$BBS_upload_size_limit = 10` (MB) and
  `$BBS_upload_count_limit = 3`: `upload_max_filesize` covers one file, `post_max_size`
  covers all files of one post plus the request overhead. The Docker image ships both values
  in `Dockerfile/php.ini`. A reverse proxy in front needs its body limit raised as well
  (nginx: `client_max_body_size 48m`).

### 2. Database Setup
- Import the database structure from `TODO/sql/db_stru.sql`
- *(Optional)* Import sample data from `TODO/sql/sample_data.sql`
  - Test account: `sysop`
  - Temporary password (must be changed upon first login): `3anzHaNg`

### 3. Configuration
- Copy files from `TODO/conf/` directory to `conf` directory (create if it doesn't exist)
- Modify the following files:
  - Site information: Edit `conf/site.conf.php`
  - Database connection: Edit `conf/db_conn.conf.php`
  - Email sending: Edit `conf/smtp.conf.php` (supports both SMTP and local sendmail)
- **Solr search** (optional): Edit `conf/solr.conf.php` if using Solr for advanced search features
  - Default configuration assumes Solr running on `localhost:8983` with core `lbbs`
  - Update hostname, port, authentication, and path as needed
  - Import schema from `TODO/solr/schema.json` into core `lbbs`
  - Install pecl/solr extension with PIE
  - For the `scripts/export_xml_to_solr.sh` indexing job, copy `TODO/conf/solr.conf.sh` to `conf/solr.conf.sh` and set the same connection details

### 4. Site Customization
- Modify `lib/common.inc.php` for site-specific configurations
- Attachment uploads: `$BBS_upload_size_limit` (MB, default 10) and `$BBS_upload_count_limit`
  (default 3). PHP must accept the same sizes: raise `upload_max_filesize` to at least the per-file
  limit and `post_max_size` to cover one post's files (12M and 48M match the defaults). A reverse
  proxy in front needs its body limit raised too (nginx: `client_max_body_size`).
- `www/` (the demo site landing pages) is a submodule of a separate repository that is  **not public**.

### 5. Directory Permissions
- Create directories (if they don't exist):
  - `bbs/cache`
  - `bbs/upload`
  - `export_xml`
  - `stat`
- Ensure the web server user has write permissions for:
  - `bbs/cache`
  - `bbs/upload`
  - `export_xml`
  - `gen_ex`
  - `stat`

### 6. Account Creation
- Create administrator and initial accounts through the registration page
- *Note:* Involves multiple database tables; not recommended to create directly in the database

### 7. Database Setup (Additional)
- Add administrator accounts, categories, and sections in the database
- Relevant tables: `admin_config`, `section_class`, `section_config`

### 8. Management and Background Jobs
- Management programs are located in the `manage` directory
- Scheduled background tasks require adding to crontab

## Docker Deployment

### Quick Start
```bash
# Clone the repository
git clone https://github.com/leafok/leafok_bbs.git
cd leafok_bbs

# Start with Docker Compose
docker compose up -d
```

### Build from Source
```bash
docker compose up --build -d
```

### Using Pre-built Images
```bash
# Pull the latest images from Docker Hub
docker compose pull

# Start the containers
docker compose up -d
```

### Configuration for Docker
1. The web application will be available at `http://localhost:8080`
2. Configuration files should be placed in `conf/` directory (mounted to `/var/www/html/conf` in the container)
3. To modify configuration:
   - Copy files from `TODO/conf/` to `conf/` directory
   - Edit the configuration files as needed
   - Restart the container: `docker compose restart`

### Persistent Data
- Database data is stored in a Docker volume (`leafok_bbs_db_data`)
- Uploaded files and cache are stored in mounted host directories

## Copyright Information
Copyright (C) 2001-2026 Leaflet <leaflet@leafok.com>

## License
This program is free software; you can redistribute it and/or modify it under the terms of the [GNU General Public License](LICENSE) as published by the Free Software Foundation; either version 3 of the License, or (at your option) any later version.
