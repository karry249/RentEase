RentEase Installation and Deployment
====================================

Fresh installation
------------------
1. Upload the RentEase folder to public_html/RentEase with FileZilla, or place it in
   C:\wamp64\www\RentEase for WAMP.
2. Create a MySQL database named rentease_db in your hosting control panel or phpMyAdmin.
3. Import database.sql. This is the full fresh-install schema and includes sample records.
4. Set the database credentials in includes/db.php for your hosting account.
5. Ensure the uploads/ folder has write permission for listing and evidence images.
6. Visit /RentEase/index.php and test registration, login, listing and checkout.

Upgrade an existing RentEase database
-------------------------------------
1. Export a backup of your existing database first.
2. Import database_upgrade.sql once. It retains current users/items/bookings while adding
   locations, image galleries, secure chat, booking history and sustainability tracking.
   For an installation already upgraded before the payment/review release, import
   database_finance_reviews_upgrade.sql once to add deposit charge history and renter reviews.
3. Upload the updated PHP, CSS and JavaScript files through FileZilla.

Marketplace workflow
--------------------
- A new listing is active immediately; it does not require listing approval.
- The item owner approves or rejects each renter request.
- Approved requests continue to Secure Payment, then become Active and later Returned.
- One account can both rent items and list items from the same dashboard.
- Personal phone numbers, emails and private pickup addresses are not exposed in public
  listing views or private booking chat.
- Cardholder details and CVV are not stored; only a payment reference and last four digits
  remain for the booking receipt and confirmed deposit charge history.
- Refundable security deposits are shown separately and do not count toward total spending
  unless the lister confirms damage or loss and applies the charge.

Demo accounts for a fresh import
--------------------------------
Administrator: admin@rentease.com / Admin@123
Renter:        demo@rentease.com / Demo@123
Lister:        lender@rentease.com / Lender@123
