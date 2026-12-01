# Runbook: changing site content from Moodle

Content that staff change in Moodle itself, without server access or a deploy.

## Home page teachers

The teacher cards on the home page and the About page are the members of the cohort **Featured teachers**
(idnumber `hikmah-featured-teachers`, created by `config/settings/045-teachers.php`).

To add or change a teacher (as a site administrator, or anyone who can edit users and cohorts):

1. **Site administration → Users → Cohorts → Featured teachers → Assign**: add the teacher's account.
2. **Edit the teacher's profile** (Site administration → Users → Browse list of users → the teacher → Edit profile):
   - **New picture**: upload a portrait photo (at least 512 px wide looks best). Without one the card shows the
     teacher's initials.
   - **Hikmah profile → Credentials**: the text under the name, one line, up to 200 characters. Up to two lines
     are shown: the text before the first ` · ` is line one, the rest is line two. Example:
     `Co-Founder, Hikmah Institute · LUMS · Aalimiyyah Graduate`.
   - **Hikmah profile → Home page order**: 1, 2, 3… The first two sit in the middle of the arc as the big cards;
     the others go outwards, left and right in turn. Teachers without a number come after the numbered ones,
     sorted by name. Phones show the teachers in this order.
3. The name shown is the account's full name (first name + last name), so put titles such as "Maulana" in the
   first name.

To remove a teacher, remove them from the cohort. Suspended or deleted accounts are left out automatically.

**Add all teachers at once.** While the cohort is empty, the home page shows the built-in list of six teachers
(`theme_hikmah\local\home2::TEACHERS`, photos in moodledata `hikmah-media/teachers/`). As soon as the cohort has
one member the built-in list is no longer used, so add every teacher (with picture, credentials and order) in one
sitting. After that the built-in list is unused.

The "Credentials" field also replaces the course's "credentials" field on the home page's featured course card
when the course's first teacher has it filled in.

The deploy only fills in Credentials and Home page order for `khizer.khalid` (from the built-in list, and only when
empty); it never adds people to the cohort or changes what staff have entered.
