# DOLIBARR ERP & CRM

![Downloads per day](https://img.shields.io/sourceforge/dw/dolibarr.svg)
![Docker hub pulls](https://img.shields.io/docker/pulls/dolibarr/dolibarr.svg)
[![Minimum PHP Version](https://img.shields.io/badge/php-%3E%3D%207.2-8892BF.svg?style=flat-square)](https://php.net/)
[![GitHub release](https://img.shields.io/github/v/release/Dolibarr/dolibarr)](https://github.com/Dolibarr/dolibarr)
[![CII Best Practices](https://bestpractices.coreinfrastructure.org/projects/5521/badge)](https://bestpractices.coreinfrastructure.org/projects/5521)

Dolibarr ERP & CRM is a modern software package that helps manage your organization's activities (contacts, quotes, invoices, orders, stock, agenda, human resources, ECM, manufacturing…).

It's an open-source software suite (written in PHP with JavaScript enhancements) designed for small, medium and large companies, foundations and freelancers.

You can freely use, study, modify and distribute it according to its license.

You can use it as a standalone application or as a web application to access it from the Internet or from a LAN.

Dolibarr has a large community ready to help you, free forums, and [preferred partners ready to offer commercial support should you need it](https://partners.dolibarr.org).

![ScreenShot](https://www.dolibarr.org/medias/dolibarr_screenshot1_1920x1080.jpg)


## LICENSE

Dolibarr is released under the terms of the GNU General Public License as published by the Free Software Foundation; either version 3 of the License, or (at your option) any later version (GPL-3+).

See the [COPYING](https://github.com/Dolibarr/dolibarr/blob/develop/COPYING) file for a full copy of the license. Other licenses apply to some included dependencies. See [COPYRIGHT](https://github.com/Dolibarr/dolibarr/blob/develop/COPYRIGHT) for a full list.


## INSTALLING

There are many different ways to install Dolibarr.

### On your own server: Using auto-installer packages 

If you have limited technical skills and you're looking to install Dolibarr ERP/CRM with just a few clicks, you can use one of the packaged versions (see the next section if you have IT knowledge):

- [DoliWamp for Windows](https://wiki.dolibarr.org/index.php/Dolibarr_for_Windows_(DoliWamp))
- [DoliDeb for Debian, Ubuntu](https://wiki.dolibarr.org/index.php/Dolibarr_for_Ubuntu_or_Debian)
- DoliRpm for Red Hat, Fedora, openSUSE, Mandriva or Mageia
- The Docker image (see the section "Using a Docker image")

Releases can be downloaded from the [official website](https://www.dolibarr.org/).

### On your own server: Using the generic step-by-step setup (recommended for IT users)

You can use any web server supporting PHP (Apache, Nginx, ...) and a supported database (MariaDB, MySQL or PostgreSQL) to install the standard version:

- Verify that your installed PHP version is supported (see [PHP support](https://wiki.dolibarr.org/index.php/Releases)).

- Uncompress the downloaded .zip archive to copy the `dolibarr/htdocs` directory and all its files into your web server root, or get the files directly from GitHub (recommended if you know Git, as it makes later upgrades easier):

  `git clone https://github.com/dolibarr/dolibarr -b x.y`     (where x.y is the main version like 9.0, 19.0, ...)

- Set up your web server to use `dolibarr/htdocs` as root if your web server does not already define a directory to point to.

- Create an empty `htdocs/conf/conf.php` file and set *write* permissions for your web server user (*write* permission will be removed once the installation is finished)

- From your browser, go to the Dolibarr "install/" page

  The URL will depend on how your web server configuration points to your Dolibarr installation. It may look like:

  `http://localhost/dolibarr/htdocs/install/`

  or

  `http://localhost/dolibarr/install/`

  or

  `http://yourdolibarrvirtualhost/install/`

- Follow the installer instructions

### On your own server: Using a Docker image

Dolibarr is also available as a [Docker image](https://hub.docker.com/r/dolibarr/dolibarr). Installation instructions are available [here](https://github.com/Dolibarr/dolibarr-docker).

### On a SaaS offer: Using ready-to-use commercial offers (support, upgrades, backups provided)

If you lack the time to install and maintain it yourself, consider exploring commercial 'ready-to-use' cloud offerings. Keep in mind that this option comes with associated costs.

A list of official SaaS offers: https://saas.dolibarr.org


### On a third-party container deployer

The following providers can run the Dolibarr container for you. "Deploy on ..." opens a page to install Dolibarr, "Go to ..." opens an installation guide. Support
for such providers can't be guaranteed.

| Provider | |
| :---: | --- |
| <img src="https://www.google.com/s2/favicons?domain=easypanel.io&sz=64" width="24" height="24" alt="Easypanel"> | <a href="https://easypanel.io/templates/dolibarr" rel="nofollow">Deploy on Easypanel</a> |
| <img src="https://www.google.com/s2/favicons?domain=elest.io&sz=64" width="24" height="24" alt="Elestio"> | <a href="https://elest.io/open-source/dolibarr" rel="nofollow">Deploy on Elestio</a> |
| <img src="https://www.google.com/s2/favicons?domain=podway.io&sz=64" width="24" height="24" alt="Podway"> | <a href="https://podway.io/start?app=dolibarr&amp;ref=docs-dolibarr" rel="nofollow">Deploy on Podway</a> |
| <img src="https://www.google.com/s2/favicons?domain=railway.com&sz=64" width="24" height="24" alt="Railway"> | <a href="https://railway.com/deploy/dolibarr" rel="nofollow">Deploy on Railway</a> |
| <img src="https://www.google.com/s2/favicons?domain=repocloud.io&sz=64" width="24" height="24" alt="RepoCloud"> | <a href="https://repocloud.io/details/Dolibarr/" rel="nofollow">Deploy on RepoCloud</a> |
| <img src="https://www.google.com/s2/favicons?domain=simafri.com&sz=64" width="24" height="24" alt="Simafri"> | <a href="https://www.simafri.com/en/guides/self-host-dolibarr/" rel="nofollow">Go to Simafri guide</a> |


## UPGRADING

Dolibarr supports upgrading, usually without the need for any (commercial) support (depending on whether you use any commercial extensions). It supports upgrading directly from any version up to 10 years old without breakage. This is unique in the ERP ecosystem and a benefit our users highly appreciate!

Follow these step-by-step instructions to seamlessly upgrade Dolibarr to the latest version:

- First, make a backup of your Dolibarr files, then see [the upgrade guide](https://wiki.dolibarr.org/index.php/Installation_-_Upgrade#Upgrade_Dolibarr).
- Verify that your installed PHP version is supported by the new version (see [PHP support](https://wiki.dolibarr.org/index.php/Releases)).
- Overwrite all old files from the 'dolibarr' directory with the files provided in the new version's package.
- On your next access, Dolibarr will redirect you to the "install/" page to follow the upgrade process.
  If an `install.lock` file exists (which blocks any further upgrade process), the application will ask you to remove the file manually (you should find the `install.lock` file in the directory used to store generated and uploaded documents; in most cases, this is the directory called "*documents*").


## WHAT'S NEW

See the [ChangeLog](https://github.com/Dolibarr/dolibarr/blob/develop/ChangeLog) file.


## FEATURES

### Main application/modules (all optional)

- Third-Parties Management: Customers, Prospects (Leads) and/or Suppliers + Contacts
- Members/Membership/Foundation management

 Product Management

- Products and/or Services catalogue
- Stock / Warehouse management + Inventory
- Barcodes
- Batches / Lots / Serials
- Product Variants
- Bill of Materials (BOM)
- Manufacturing Orders (MO)
- Workstations / Workplaces

 Customer/Sales Management

- Customers/Prospects + Contacts management
- Opportunities or Leads management
- Commercial proposals management (online signing)
- Customer Orders management
- Contracts/Subscription management
- Interventions management
- Ticket System (+ Knowledge management)
- Partnership management
- Shipping management
- Customer Invoices/Credit notes and payment management
- Point of Sale (POS)

 Supplier/Purchase Management

- Suppliers/Vendors + Contacts
- Supplier (pricing) requests
- Purchase Orders management
- Delivery/Reception
- Supplier Invoices/Credit notes and payment management
- INCOTERMS

 Finance/Accounting

- Invoices/Payments
- Bank accounts management
- Direct debit and Credit transfer management (European SEPA)
- Accounting management
- Donations management
- Loan management
- Margins
- Reports

 Collaboration

- Shared calendar/agenda (with `ical` and `vcal` import/export for third-party tools integration)
- Projects & Tasks management
- Event organization
- Ticket System
- Surveys

 HR - Human Resources Management

- Employee leave management
- Expense reports
- Recruitment management
- Employee/staff management
- Timesheets

### Other applications/modules

- Electronic Document Management (EDM)
- Bookmarks
- Reporting
- Data export/import
- Barcodes
- LDAP connectivity
- Click-To-Dial integration
- Mass emailing
- RSS integration
- Social platforms linking
- Payment platforms integration (PayPal, Stripe, Paybox...)
- Email-Collector
- AI support via API
- APIs (REST)
- Embedded AI features

(around 100 modules available by default, 1000+ addons at the official marketplace Dolistore.com)

### Other general features

- Multi-Language Support (Localization in most major languages)
- Multi-users and groups with fine-grained permissions
- Multi-Currency
- Multi-Company (by adding an external module)
- Very user-friendly and easy to use
- Customizable dashboards
- Highly customizable: enable only the modules you need, add custom fields, choose your skin, several menu managers (can be used by internal users as a back-office with a particular menu, or by external users as a front-office with another one)
- Easily adaptable and extensible, using external modules or with the help of AI
- Code that is easy to understand, maintain and develop (PHP with no heavy framework; trigger and hook architecture)
- Support for many country-specific features:
  - Spanish Tax RE and IRPF
  - French NPR VAT rate (VAT called "Non Perçue Récupérable" for DOM-TOM)
  - Canadian double taxes (federal/province) and other countries using cumulative VAT
  - Tunisian tax stamp
  - Argentinian invoice numbering using A, B, C...
  - Greek features: fetching customer VAT details from AADE, all invoice types, myDATA (free external module)
  - ZATCA e-invoicing QR code
  - Compatible with [European directives](https://commission.europa.eu/topics/taxation_en) (2006/112/EC ... 2010/45/EU)
  - Compatible with data privacy rules (Europe's GDPR, ...)
  - ...
- Flexible PDF & ODT generation for invoices, proposals, orders...
- ...

### System Environment / Requirements

- PHP
- MariaDB, MySQL or PostgreSQL
- Compatible with all cloud solutions that meet the PHP & MySQL or PostgreSQL prerequisites.

See the exact requirements on the [Wiki](https://wiki.dolibarr.org/index.php/Prerequisites).

### Extending

Dolibarr can be extended with a lot of other external applications or modules from third-party developers available at the [DoliStore](https://www.dolistore.com).


## WHAT DOLIBARR CAN'T DO YET

These are features that Dolibarr does **not** yet fully support:

- Task dependencies in projects
- Payroll module
- Native embedded webmail, but you can send emails to contacts from Dolibarr with, e.g., offers, invoices, etc.
- Dolibarr can't make coffee (yet)


## DOCUMENTATION

Administrator, user, developer and translator documentation is available along with other community resources in the [Wiki](https://wiki.dolibarr.org).


## CONTRIBUTING AND RELEASE PROCESS

This project exists thanks to all the people who contribute.
Please read the instructions on how to contribute (report a bug/error, request a feature, send code, ...): [Contributing](https://github.com/Dolibarr/dolibarr/blob/develop/.github/CONTRIBUTING.md)

An overview of the contributors:

[![Dolibarr](https://opencollective.com/dolibarr/contributors.svg?width=890&button=false)](https://github.com/Dolibarr/dolibarr/graphs/contributors)

The release process is described in the file dev/build/makepack-howto.md.


## CREDITS

Dolibarr is the work of many contributors over the years and uses some fine PHP libraries.

See the [COPYRIGHT](https://github.com/Dolibarr/dolibarr/blob/develop/COPYRIGHT) file.


## NEWS AND SOCIAL NETWORKS

Follow the Dolibarr project on:

- [LinkedIn](https://www.linkedin.com/company/association-dolibarr)
- [Mastodon](https://pouet.chapril.org/@dolibarr)
- [BlueSky](https://bsky.app/profile/dolibarr.org)
- [Threads](https://www.threads.net/@dolibarr)
- [X](https://x.com/dolibarr)
- [Facebook](https://www.facebook.com/dolibarr)
- [Reddit](https://www.reddit.com/r/Dolibarr_ERP_CRM/)
- [YouTube](https://www.youtube.com/user/DolibarrERPCRM)
- [GitHub](https://github.com/Dolibarr/dolibarr)


## Sponsors

Support this project by becoming a sponsor. Your logo will show up here. 🙏 [Become a sponsor/backer](https://opencollective.com/dolibarr#backer)
