# Email tool (listmonk)

Newsletters and course announcements, for people who asked for them. listmonk runs beside Moodle on our own server; the
plugin `local_hikmahnews` keeps the two in step. Moodle's own emails (payments, classes, passwords) are not touched.
It is **off** until `NEWS_ENABLED=1`; with it off, nothing of it runs.

## Everyday use

1. Moodle → Site administration → Users → **Email tool** → *Open the email tool*.
2. Campaigns → copy one of the three *Example* campaigns (course announcement, newsletter, simple note).
3. Change the name, subject and text, and replace everything in [square brackets]. The greeting with the first name, the
   logo and the unsubscribe link are added by themselves. For links that should be counted, tick *Track link*.
4. Choose the audience under *Lists*. Someone on two chosen lists gets one email.
5. Send a test to yourself (your address must be in `NEWS_TEST_EMAILS`) and read it on a phone.
6. An Approver presses *Start campaign*, or sets *Send later*. A Writer cannot.
7. Results are on the Email tool page in Moodle. Watch clicks; opens are unreliable.

Staff logins: listmonk → Users, one per person, role **Writer** or **Approver**, and switch on two-factor login.

**Never restart the server or listmonk while a campaign is sending: pause it first.** listmonk saves its place before
sending, so after a crash or restart a few people miss the email (6 of 60 in our test; nobody gets it twice) although it
says "Finished". The Moodle page then says "Interrupted". Pausing and continuing misses nobody.

## Who gets emails

- Account holders who ticked the news box, and visitors who used the footer form and confirmed by email.
- Never: demo, suspended or unconfirmed accounts, staff and teachers, people who turned off all email, and learners whose
  date of birth says under 18. An account without a date of birth is included.
- Audiences: everyone, all learners, no course yet, paid, free only, newsletter only, one per course, one per country.
- Copied to listmonk: email, name, country, audiences, where and when permission was given. Nothing else.
- Every 5 minutes. Unsubscribing in an email unticks the box in Moodle; unticking in Moodle removes the person from
  listmonk. If listmonk cannot be read, nobody is added.
- A failed address or spam complaint is blocked for good, even if the box is ticked again. To lift it, unblock the person in
  listmonk and delete the `blocked` row in `local_hikmahnews_suppress` (hash of the address).
- Opens and clicks are counted as totals, never per person.

## Switching it on (live server)

Not done yet. Needs a planned quiet hour: the release changes `compose/` and `docker/caddy/` (`deploy-live.sh --infra`).

1. **Owner decides:** who writes, who approves, which inbox gets replies, the postal address for the footer, and approves
   the privacy policy text below.
2. **DNS (Cloudflare):** `news.<domain>` → the server's IP address, proxied like the main site.
3. **Amazon SES (Mumbai):** a new domain identity `news.<domain>` with Easy DKIM and custom MAIL FROM
   `bounce.news.<domain>`; add the DNS records it shows. Using its own name keeps the reputation of course emails separate.
   Create SMTP credentials for it, and a configuration set `hikmah-news`.
4. Deploy the release. Then on the server:
   `HIKMAH_ENV=prod scripts/server/enable-news.sh news.<domain> "Hikmah Online <hello@news.<domain>>" <reply inbox>`.
   It generates the passwords and shows the first password question once.
5. In `.env.prod` fill in `NEWS_SMTP_HOST` (`email-smtp.ap-south-1.amazonaws.com`), `NEWS_SMTP_USER`,
   `NEWS_SMTP_PASSWORD`, `NEWS_SES_CONFIGURATION_SET=hikmah-news`, `NEWS_POSTAL_ADDRESS`, `NEWS_TEST_EMAILS`. Run the
   command of step 4 again. The course emails' `SMTP_*` settings are never used for this.
6. **Bounces:** SNS topic (Mumbai, signature version 1) → HTTPS subscription `https://news.<domain>/webhooks/service/ses`;
   in the configuration set, send *bounces* and *complaints* to that topic. listmonk confirms the subscription itself.
7. Check with Amazon's test addresses `bounce@simulator.amazonses.com` and `complaint@simulator.amazonses.com` (put them on
   the staff test list): both must turn *blocklisted*. Send all three examples to staff on Gmail, Outlook and an iPhone; in
   Gmail, *Show original* must say PASS for SPF, DKIM and DMARC, and Gmail must offer *Unsubscribe*.
8. First campaign: a small audience. In SES, watch bounces (stay under 5%) and complaints (under 0.1%).

Check the numbers on the Moodle page before the first campaign: *can be emailed* should be close to the number of people on
Users → Newsletter list.

Switch off: `NEWS_ENABLED=0`, `docker stop hikmah-listmonk-1`, `scripts/configure.sh`, then recreate `caddy`. The data stays.

## Server notes

- Its own database `listmonk` in our PostgreSQL. About 35 MB of memory, limited to 256 MB.
- Open to the internet: unsubscribe pages, tracked links, pictures, "view in browser", Amazon's notices. Everything else asks
  for the gate password, then a login. Moodle's API token does not work from outside, and it cannot start a campaign.
- Settings, templates and roles are code (`config/settings/160-news.php`, `plugins/local/hikmahnews/listmonk/`,
  `scripts/news-setup.sh`); changes made to them inside listmonk are put back.
- Sends 2 emails a second.
- `scripts/backup.sh` and `restore.sh` include it. After a restore, running and scheduled campaigns are paused. People who
  unsubscribed after the backup was made are on the list again: compare before sending. A deploy backup (`--deploy`) holds
  only Moodle's database.
- The upgrade rehearsal and sites that may not send email leave it alone. On staging only addresses in
  `STAGING_MAIL_ALLOWLIST` are copied.
- Upgrade: change version and checksums in `versions.lock`, then `scripts/dc.sh build listmonk && scripts/news-setup.sh`
  (it refuses while a campaign is sending). A Moodle deploy does not rebuild or restart it.

## Privacy policy: draft for the owner

Publishing a new version makes every learner accept it again, so this is not in `config/settings/policies/` yet.

> **News emails.** If you tick the news box or sign up in the footer, we email you news and course announcements. We keep
> your email address, name, country, the courses you joined and whether you paid for one, to choose which news fits you, and
> when you gave permission. The emails are sent from our own server through Amazon Web Services. We count how many times an
> email is opened and its links are clicked, as totals; we do not record who did it. Every email has an unsubscribe link. If
> you unsubscribe, we keep only a coded form of your address, so that we do not email you again.
