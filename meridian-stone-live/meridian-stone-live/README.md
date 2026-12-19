# Meridian & Stone: live system (v4: staff roles and offers)

1. Database. Ran upgrade-v3.sql before? Run database/upgrade-v4.sql ONCE. Never ran v3? Run upgrade-v3.sql, then upgrade-v4.sql. Fresh install: setup.sql only.
2. Replace your old project folder with this one and double-click start.bat.
3. Sign in: admin@meridianandstone.com / meridian2026 (role: super_admin). Invite staff from the Staff page.
4. Online: deploy website/ to Vercel (set window.MS_API in config.js), host api/ + MySQL on a PHP host, and update the URLs in api/config.php.
