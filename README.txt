RINA SUENELLE — DIARY (v3 upgrade)

NEW
- Background photo: from the editor Settings you can upload one background photo for the whole diary site.
- Settings (menu link "Settings", both pages): Light / Dark / System theme, reading text size. Saved per device.
- Top bar stays visible while scrolling (homepage + editor).
- Real editor login (session based). Drafts/archives are no longer visible to the public.
- Reading time, "Copy link" on every diary (opens directly to that diary), live word count.
- Safer saving: saving one diary no longer rewrites all others or resets reaction counts.
- Database updates itself automatically on first load (no need to run feature-migration.sql).
- Removed "Reset demo content" and the automatic sample diaries (unsafe on a live site).

SET UP (WordPress hosting / cPanel)
1. cPanel > MySQL Databases: create a database + user. phpMyAdmin > Import > database.sql
   (If you already have diary_db with entries, DON'T import; just set config.php to it.)
2. Edit config.php: database details. Until you change ADMIN_PASSWORD from "change-me-now" the editor stays open like before; set a username + strong password to lock it.
3. Upload this whole folder (including your assets/ folder with about-rina.png and
   featured-journal.png, which were not in the zip) to public_html/diary/
4. Make sure the uploads/ folder is writable (permission 755, or 775 if uploads fail).
5. Open yourdomain.com/diary/ . Log in with "Go to Editor".
6. In WordPress: Appearance > Menus > Custom Links > https://yourdomain.com/diary/
   (or add a page with a Custom HTML block: <iframe src="/diary/" style="width:100%;height:100vh;border:0"></iframe>).
   A direct link/menu item gives the best result; inside an iframe the top bar sticks to the frame.

FILES TO REPLACE IN YOUR CURRENT PROJECT: everything in this folder, plus the new css/theme.css,
js/settings.js, config.php, .htaccess, uploads/.htaccess. Hard refresh after uploading (Ctrl+F5).
Use HTTPS on the live site so the login session cookie is secure.

OWNER TOOLS (v3.1)
- Editor > Settings > "Customize website": website name, tagline, notes, quote, About text + photo, Latest Entry photo,
  background photo, accent/page colours, font style, flower decorations on/off, social links. Empty = hidden. "Reset everything to blank" clears all of it.
- Settings (also has "Back to website" and "Log out" in the editor): Light/Dark/System and Small/Medium/Large text size.
- The site ships blank: no sample diaries, no placeholder text or pictures. Old test diaries already in your database can be removed
  from Editor > Archives (archive, then Delete permanently).
