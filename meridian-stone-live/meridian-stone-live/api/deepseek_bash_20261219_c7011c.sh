# Copy this to .env (never commit .env) and fill in real values.
# On your host, set these as environment variables via the panel instead.

DB_HOST=localhost
DB_NAME=meridian
DB_USER=ms_app
DB_PASS=change-me

# Generate: php -r "echo bin2hex(random_bytes(32));"
JWT_SECRET=

# Comma-separated. No trailing slash.
ALLOWED_ORIGINS=https://meridian-and-stone.vercel.app,https://admin.meridianandstone.com

SITE_URL=https://meridian-and-stone.vercel.app
ADMIN_URL=https://admin.meridianandstone.com/admin.html
PUBLIC_API_URL=https://api.meridianandstone.com

NOTIFY_EMAIL=desk@meridianandstone.com
OFFICE_ADDRESS=412 Marchmont Row, Los Angeles, CA 90024

MAIL_FROM=Meridian & Stone <onboarding@resend.dev>
MAIL_REPLY_TO=desk@meridianandstone.com
RESEND_KEY=

TIMEZONE=Europe/London