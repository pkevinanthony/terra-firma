Provider logos for Email Delivery
=================================

Terra Firma doesn't ship other companies' logos. To show them on the
mailer tiles, add each provider's official logo file named after its id:

  default.svg  (or .png / .webp / .jpg)   Default (PHP mail)
  sendgrid.svg  (or .png / .webp / .jpg)   SendGrid
  mailgun.svg  (or .png / .webp / .jpg)   Mailgun
  brevo.svg  (or .png / .webp / .jpg)   Brevo
  postmark.svg  (or .png / .webp / .jpg)   Postmark
  resend.svg  (or .png / .webp / .jpg)   Resend
  amazonses.svg  (or .png / .webp / .jpg)   Amazon SES
  sparkpost.svg  (or .png / .webp / .jpg)   SparkPost
  smtp2go.svg  (or .png / .webp / .jpg)   SMTP2GO
  mailjet.svg  (or .png / .webp / .jpg)   Mailjet
  elasticemail.svg  (or .png / .webp / .jpg)   Elastic Email
  microsoft.svg  (or .png / .webp / .jpg)   Microsoft 365
  gmail.svg  (or .png / .webp / .jpg)   Gmail / Google Workspace
  zoho.svg  (or .png / .webp / .jpg)   Zoho Mail
  sendlayer.svg  (or .png / .webp / .jpg)   SendLayer
  smtpcom.svg  (or .png / .webp / .jpg)   SMTP.com
  smtp.svg  (or .png / .webp / .jpg)   Other SMTP

Where to put them (either works):
  wp-content/terra-firma-logos/   <- recommended: survives plugin updates
  wp-content/plugins/terra-firma/assets/mailers/   (this folder)

Tips
- Get logos from each provider's brand or press page, and follow their
  usage guidelines.
- SVG looks sharpest. Horizontal logos up to about 3:1 fit best.
- Providers without a file keep the coloured initials badge.
- Developers can also use the terra_firma_mail_logo filter:
    add_filter( 'terra_firma_mail_logo', function ( $url, $id ) { return $url; }, 10, 2 );

Cloud storage logos (Backups → Cloud sync) use the same folders, named:
  cloud-gdrive.svg   cloud-dropbox.svg   cloud-ftp.svg
