# CHANGELOG - LeafOK BBS

Chinese version: [CHANGELOG.zh_CN.md](CHANGELOG.zh_CN.md)

## December 2026

- Added a mobile theme with main, list and article views
- Added H5 theme by @ytht
- Added web-based terminal client for LBBS
- Restored database schema for Innbbsd
- Restored server-side support for BBSviewer, including downloadable packages of generated excerpt pages
- Renamed site messages to letters, adding an optional subject and a letter type
- Added valid attachment count to articles

## November 2026

- Fixed SQL injection in favorites, messages, user and upload handling
- Refactored web pages to render through the theme layer

## October 2026

- Forced re-login after a password change

## September 2026

- Fixed bugs in IP masking, UTF-8 string processing and directory removal

## January 2026

- Added Docker container deployment support
- Integrated Apache Solr to provide full-text advanced search

## November 2025

- Refactored the LML (Lightweight Markup Language) renderer with a new implementation
- Minor enhancements and bug fixes

## June 2025

- Updated the database schema for LBBS (terminal server version)
- Minor enhancements and bug fixes

## April 2025

- Replaced the MyISAM storage engine with InnoDB
- Migrated from GBK to UTF-8 encoding for both data and web pages
- Separated backend logic and web view for major features
- Added a user timezone setting
- Added theme support for major features
- Multiple feature enhancements and bug fixes

## February 2025

- Purged Innbbsd-related data and programs
- Purged BBSViewer-related programs (both server and client)

## August 2003

- Added Innbbsd, providing INN transport features between LeafOK BBS and INND service

## May 2003

- Added BBSViewer, a Windows desktop application for viewing posts

## January 2001

- Initial release of LeafOK BBS, a web-based bulletin board system
