# Changelog

All notable changes to Raumteiler. Version numbers follow [Semantic Versioning](https://semver.org).

## 1.4.2

- Inter is the only typeface again, Bricolage Grotesque is removed
- Main titles and dashboard numbers are larger and bolder
- Dashboard: the labels continue the number above them, with singular and plural ("1 Belegung heute")
- Fixed: the number of own bookings on the dashboard stopped at 8 and included rejected ones, the number of pending
  ones included past bookings
- Fixed: digits in date and time fields looked different from the rest of the text in Safari

## 1.4.1

- The page "Über Raumteiler" links to the source code; modified versions set their own address with `SOURCE_URL`
- Demo data and the sample e-mail use made-up places

## 1.4.0

- Security updates of the PHP and npm packages, most importantly for checking e-mail addresses
- Installer for web hosts without SSH: upload one file, then follow the wizard in the browser
- Updates with one click for these installations: signed packages, database backup, automatic way back
- Raumteiler is now licensed under the AGPL, version 3 or later
- Main titles and dashboard numbers use the typeface Bricolage Grotesque
- Fixed: internal pages were wider than the screen on phones
- Scheduled tasks no longer start separate processes, which many web hosts forbid

## 1.3.0

- The app is now called Raumteiler (formerly Heimbuchung)
- Demo data in the settings: bookings, optionally with rooms, clubs and users
- Demo mode while demo data is loaded: badge, e-mails only to registered users, the own domain and invited people
- Approvals: no "approve as admin" checkbox with a single club; admins without a club see that they approve for all
- Page editor: H3 button; H2 and H3 replace an existing heading
- Header shows the name of the house first
- Page "Über Raumteiler" with credits, licenses and the version number
- Security updates of the PHP packages

## 1.2.0

- Sign in without a password: passkeys, Apple and Google

## 1.1.1

- New typeface: Inter instead of Instrument Sans

## 1.1.0

- Rooms can be closed for guests and for other clubs
- Switches in the page editor and for school holidays

## 1.0.0

- First release
