# Prayer Rule

A WordPress plugin for keeping a private Old Believer prayer rule: the daily
cycle of services kept by kathismas and Jesus Prayers, a built-in Psalter, and
a record of what was kept, with reports and optional sharing with a chosen
member (a nastavnik).

**Status:** 1.0. The daily cycle of services from the Home Ustav (1910),
with the day's dismissals, zapevy, bows and fasting, Pascha and Bright Week,
the Psalter in four translations, and an optional daily Scripture reading.
Anyone can read on the reading page; members can keep a private encrypted
rule, mark each service and reading as kept, see weekly and monthly reports,
and share their rule and record with a nastavnik.

## The reading page

Put `[prayer_rule]` on any page. A member chooses the day and the service
and reads it, with the day's church date, commemorations and fasting, and
their own kathismas or ladders in place.

A member can set up a private rule there: which services they keep, the
portion for each, the next kathisma, the Psalter translation. They then
mark each service as kept; the next kathisma moves on by itself, and a
change made more than 7 days after the day is marked "corrected later".
Under "My record" they see reports by week or month: each service kept on
how many days, the days with the whole rule kept, kathismas read (and how
many times the whole Psalter), ladders of the Jesus Prayer, and a month
calendar. They can print a report or download their whole record as a CSV
file. All of this is worked out in their browser from the decrypted record.
Without a private rule, the settings of a logged-in reader are kept with the
account, the same on every device, but not encrypted (1.10.0; user meta
`prayer_rule_choices`, includes/class-choices.php); setting up a private rule
moves them into it and deletes them there. A visitor's stay in the browser.

### Choosing the prayers (1.10.0)

The amounts the Small Ustav gives for each service are offered first; "another
amount…" takes any number of kathismas (1–20) or Jesus Prayers (1–10,000; kept
as ladders of 100, so 33 prayers are 0.33), and in the Cell Rule any number of
prayers to the God-bearer (`gb`).

"Choose the prayers", over the service and on each service in My rule, lists
everything said in it, in order: each prayer can be switched off for that
service, opened and read, and written in the reader's own words, for every
service where it is said or only for this one. What is said at the kathismas
stands after the service's own prayers, then what belongs only to Great
Saturday evening, Pascha or Bright Week. The psalms are not rewritten: they
follow the translation chosen.

It is kept in the rule as `rule.custom` = `{ off: { service: { key: title } },
words: { "slug" or "service/slug": { t, n } } }` and applied in the browser
(`inOwnWords` in assets/reader.js); the site is not told what is left out, nor
sent anyone's words with a service. Render::with_keys gives each item of an
order its key: a prayer's short name, `psalm:…`, `dismissal`, `additions`, or for
a line a mark made from its words. So renaming a prayer's short name, or
rewording a `>` or `!` line of an order, makes a new item that is said again.
With `marks` in the request, what the day fills in ([bow], [zapev …], [saint],
[psalm …]) comes wrapped in `.pr-tok`, and is put into the reader's words where
they have the same mark. Own words are only ever shown as text, never HTML.

A nastavnik (a parent, for a child) has the same page and amounts under
"Suggest a change to the rule"; the member sees what would be left out and can
read the new words before accepting. Two devices saving at once keep each
other's changes to the prayers.

Every service begins with the entrance bows and ends with the departing
bows, whatever its order says (they are added where an order lacks them;
the paschal form at Pascha and in Bright Week). Just before the departing
bows the page offers "go straight on" to the next service: the departing
bows are then left out, and the next service opens without its entrance
bows (with a button to show them). A service chosen any other way begins
with them.

The psalms show as continuous text, each psalm (or its part in a stasis)
one paragraph; a member can switch to one verse per line in the Psalter
settings.

With the Commandments plugin (0.2.1 or later), the Scripture reading of the
present day opens with one of Christ's commandments, with a button to mark it
studied. It is never shown in the services. That mark belongs to the
Commandments plugin: it is saved with the member's account there, not in the
encrypted record here, and is not shared with a nastavnik.

Under "Nastavnik" a member can share their rule and record with any
number of people (each must have set up a private rule of their own). The
nastavnik sees the rule, the reports and the record, and can send messages
and suggested changes to the rule; the member accepts or declines each
suggestion. Either side can end a share.

### Children (1.11.0)

A member with a private rule can keep profiles for children under "Children":
each has a rule and a record of its own, with no account, email address or
password. A profile begins as a copy of the parent's rule, of another child's, or
as the book has the services. The strip of names over the services ("Me", then
each child) shows whose is open and changes it; whatever is changed or marked while a
child's is shown is the child's.

The same strip stands over the Bible reader and the commandments (Commandments 0.26 and
later), and the choice is one for all of them (1.12.0; assets/people.js,
includes/class-people.php). It lasts for the browser tab. The names are known in a browser
from when the private rule was open there (localStorage `prayerRule.people.<user>`; "lock it
now" and logging out remove them). Chapters marked as read and commandments marked as
studied go to whoever is shown, and "Anna's record" lists both. They are kept in the
child's row (columns `bible`, `commandments`), as a member's own are in user meta: not
encrypted. Another plugin calls `prayer_rule_people_enqueue()` for the script, asks
`PrayerRule\Children::target( $request )` whose a request is, and keeps its list with
`marks` and `change_marks`; the filter `prayer_rule_child_progress` adds it to the record.
On a child's device, a Bible page itself follows Prayer Rule → Settings → Who may read:
where that is not "everyone", the page needs a login.

A child's own device opens the profile by a link the parent makes
(`<page>#child=<id>.<token>.<key>`), once; it is then kept in that browser
(`prayerRule.child`). The page there shows only that child's services, in the
rule the parent set, and the child marks them as kept. "Hand over this device" does the
same in the browser the parent is using, and locks the parent's own rule. The
reading then works even where reading is limited to members, as long as the
parent may keep a rule. A new link ends the old one.

Each profile is encrypted with a key of its own (table `prayer_rule_children`,
includes/class-children.php). That key, the name and the link's token are in the
parent's encrypted rule (`rule.children`) and are left out of what a nastavnik
is sent (`forShare`). The part of the link after # is not sent when the page is
opened; the page sends the id and token, never the key, with its requests, and
the site keeps a hash of the token. With the token the site accepts the record
only, never the rule. So where the reading has got to is kept with the record
(`log.at`). Erasing the private rule erases the profiles.

In reader.js, `ME` is the member's own rule and record, `K` the child shown and
`KID` the link on a child's device; V.rule and V.log are the ones shown.

### Who may use it (Prayer Rule → Settings)

- **Who may read**: everyone without logging in (the default), anyone
  logged in, or only those who may keep a private rule. Readers without a
  private rule choose their portion and Scripture bookmarks on the page, kept
  with their account, or only in their browser when not logged in.
- **Who may keep a private rule**: anyone logged in, or members of chosen
  Paid Memberships Pro levels. This covers the record and nastavnik sharing.
  A nastavnik is found only by exact username or email, only by such a
  member, and only among such members.

For visitors to read, the page with `[prayer_rule]` must not itself be
restricted by Paid Memberships Pro. Visitors send no REST nonce, so a page
cache serving the page to them does no harm.

## Privacy

Each member's rule and record are encrypted in their own browser
(`assets/reader.js`, WebCrypto) before they are saved:

- a random 256-bit key encrypts them (AES-GCM);
- that key is stored only wrapped, once under the member's passphrase and
  once under a one-time recovery code (PBKDF2-SHA-256, 600,000 iterations);
- the passphrase, the recovery code and the key never leave the browser.
- once opened, the key is kept in that browser tab until it is closed or
  locked; a member can tick "Keep it open on this device", and it is then
  kept in the browser's local storage for 30 days or until "lock it now"
  (still never sent to the site).

For sharing, each member also has an ECDH (P-256) key pair: the public
half is stored on the site, the private half sealed with the member's key.
A member and a nastavnik derive the same key from their two key pairs
(ECDH, then HKDF-SHA-256) and use it to encrypt the shared copy of the rule
and record and every message (`includes/class-sharing.php` stores only
ciphertext). Both see the same short safety code; comparing it in person or
by phone shows that no one has swapped a key.

The site keeps one row of ciphertext per member (`includes/class-vault.php`)
and cannot read it; nor can its administrators or its host. They can see
only that a member has set up a rule, its size and when it last changed,
and who shares with whom and when they write — never what. (A logged-in reader
without a private rule has settings in the account that are not encrypted; the
page says so.) (Commandments marked
as studied are another plugin's record and are not encrypted.) A
lost passphrase can be replaced with the recovery code; if both are lost,
no one can open the rule. Deleting the plugin keeps these rows.

The code is public so anyone can check this claim.

## Psalter

Four English translations, all with the Greek and Slavonic (LXX) psalm
numbering and without titles:

- Coverdale, from the 1662 Book of Common Prayer (default)
- King James Version
- Douay-Rheims (Challoner)
- Brenton's English Septuagint

`tools/fetch_sources.py` downloads the source texts into `sources/` (not kept
in git); `tools/build_psalter.py` turns them into `data/psalter.json`, which
the plugin loads into its own table on activation (and again whenever the
file changes).

## Home Ustav

`tools/ustav/home-ustav.txt` holds the English translation of the Home
Ustav (1910) chapter on prayer at home: the openings and endings of the six
services, the cell rule, the prayers before sleep, the dismissals for the
week and the daily additions. The prayers before sleep (fol. 175v-184) are
the order "bedtime": a member can add them after the Cell Rule under My
rule; they are part of the Cell Rule and are not counted apart.

The penitential troparia and prayer after each of the 20 kathismas (from the
Psalter) are the prayers "troparia-after-kathisma-1" … "-20". After a
kathisma they follow the Trisagion through the Our Father, and "O come, let
us worship" follows them when another kathisma comes next. They are always
said in Great Lent; a member can switch them on for the whole year under My
rule (the Psalter). `tools/ustav/feasts.txt` holds the dismissals for the feasts of
the year and of the Triodion and Pentecostarion, each with the dates it
applies to. `tools/ustav/fasting.txt` holds chapter 1, on the fasts: for
each period the general rule, the other typika, and a short line for each
day of the week. `tools/ustav/zapevy.txt` holds the zapevy for the whole
year (the refrains said with the prostrations in the daily additions): for
the days of the week, for dated feasts and saints, and for the Triodion.
From the evening of Great Saturday to Bright Saturday, each service uses
its own Pascha or Bright Week order (the "… (Home Ustav)" orders for Pascha and
Bright Week on the Orders screen, from the Home Ustav fol. 184v-205); from
Thomas Sunday to the leave-taking of Pascha, "Christ is risen" thrice is said
in place of "O Heavenly King", and "Shine, shine" still takes the place of
"It is truly meet".
`tools/build_ustav.py` turns it into `data/ustav.json`. The plugin adds
these as ordinary Prayers and Orders the first time an administrator opens
the admin, and again whenever the file changes: missing ones are added,
and ones nobody has edited since an earlier version are brought up to
date. Anything edited on the site is left alone.

## Scripture

Three whole Bibles for the Scripture reading, from eBible.org (public domain):
the KJV with the Apocrypha, the Douay-Rheims (Challoner, 1899) and Brenton's
Septuagint (Old Testament only). Each keeps its own book order, names and
numbering.

    python3 tools/fetch_bibles.py     # once: downloads into sources/bibles/
    python3 tools/build_bibles.py     # writes data/bible-*.json.gz and data/bibles.json

The site loads each translation into its own table the first time an
administrator opens the admin after it changes (Prayer Rule → Scripture shows
what is loaded and any chapter).

On the members' page, "Scripture" beside the services shows the day's reading.
In the Scripture reading window each member sets chapters for the Gospel, the Apostle
(Acts, the Epistles, Revelation) and the Old Testament (with the deuterocanonical
books; the Psalms optional), the translations, and where each section has got
to. Marking the reading as done moves the bookmarks on; the reading starts
again at the end.

Each section can be read every day, every other day, once a week on a set day,
or once a week on any day of the week (Sunday to Saturday). Each section of the
day has its own "Mark as read" button. Sections not due are listed under the
day's reading with when they come next, and "Read it now" opens one to read
ahead; a section read ahead counts for its next day due.

My record counts the reading apart from the services: a Scripture table (read
of due, per section), Scripture columns in the week, a mark in the month, and
the chapters in the CSV. A nastavnik sees the same in the shared record and can
suggest chapters and how often for each section.

## Commentary links

With the Patristic Commentary plugin active, a chapter or psalm of the Scripture
reading that has commentary gets a small "Commentary" link beside its heading
(never in the services, so nothing distracts at prayer); it opens the commentary in a pop-up
(Ctrl-click: the full page). Without that plugin, or where there is none, nothing
is shown. includes/class-commentary.php matches the Bibles' numbering to the
commentary's (bibletr's): the KJV and Wycliffe Psalms are numbered as in the
Hebrew, so their Psalm 51 links to the commentary on Psalm 50; Brenton's Esdras II
11–23 is Nehemiah; Brenton's Jeremiah from 25 and Proverbs from 24 get no links. The KJV's and Wycliffe's
"Rest of Esther" (10:4–16:24, numbered as in the Latin) is Esther 10–16, as in bibletr.

### Verse by verse (1.3.2, with Patristic Commentary 0.4.0)

In the Scripture reading and on the Bible pages (never in the services or the Psalter),
the number of a verse that has commentary of its own is tinted; clicking it opens only
what the Fathers say on that verse, with "Read on in …" and "All the commentary on
Romans 8" to read it in its place. bibletr numbers verses as the KJV does outside the
Psalms (checked: 1,204 of 1,205 chapters alike), so the KJV gets them, and the Douay-Rheims,
Wycliffe and Brenton wherever a chapter is numbered exactly like the KJV's. Not in the
Psalms for now (bibletr follows the Slavonic verse division there), nor in a chapter that
is two places at once (Brenton's Malachi 3), nor when the member has turned verse numbers
off. Note: the Douay-Rheims (after the Latin) has Matthew 5:4 and 5:5 the other way round;
the lemma at the head of each entry shows which verse it means.

### The site's articles and canons (1.7.0, with Scripture Index)

On the Bible pages, a verse that the site's Church Fathers' articles, canons or Old Believer
articles cite or quote has their number after it; it opens them under the verse, each with the
passage and a link to it. What speaks of the chapter as a whole (or of more than twelve verses at
once) stands under the chapter. includes/class-articles.php asks Scripture Index for them
(`scrx_chapter()`), which numbers everything as the KJV; `data/verse-map.json`, made by
`python3 tools/build_verse_map.py`, says where each verse of the Douay-Rheims, Wycliffe and Brenton is there.
Run it again if those files change. Never in the services or the Scripture reading. Without Scripture
Index nothing is shown.

The entries of the calendar's Prolog that quote the verse stand last, each under its day, with a link that opens it
in the calendar (1.9.1, with Scripture Index 0.4.0).

Editors have "Remove from the reader" under each passage, with Undo (1.9.0, with Scripture Index 0.3.0, which keeps
what was removed: includes/class-off.php there). It leaves the reader under every verse it speaks of. What
was removed from all commandments in the Commandments plugin is left out too. Visitors see no such buttons.

Under each passage "Read in context" opens the paragraphs about it in the article, and a passage that says
little more than the verse is shown with what stands before and after it (1.9.2, with Scripture Index 0.5.0:
includes/class-context.php there). Passages chosen in Commandments for a verse by their subject stand among the
others; in a debate each speaker has his own. Plain quotation marks are shown curly.

## The Bible pages (1.3.0; Psalms in the Greek numbering from 1.3.1; the reader from 1.4.0)

The four Bibles, to read on the site, on one page "Bible" holding
`[prayer_rule_bible]` (made when an administrator first opens the admin; move or
rename it and the addresses follow):

    /bible/                          the reader (where the reader last was, else Matthew 1)
    /bible/kjv/                      the books, by testament (the KJV's Apocrypha apart)
    /bible/kjv/psalms/               the chapters; a dot marks those with commentary,
                                     and any introductions in the commentary are listed
    /bible/kjv/romans/8/             the chapter
    /bible/kjv/romans/8/?with=dra    … with the Douay-Rheims beside it

Every Psalter is numbered as in the Septuagint, as the Church reads it. The KJV and
Wycliffe (whose files number the Psalms as in the Hebrew) are put together into the
Greek psalms the way the Psalter here does it: Psalm 9 = 9 + 10, 113 = 114 + 115, 114 and
115 = 116:1–9 and 10–19, 116–145 = 117–146, 146 and 147 = 147:1–11 and 12–20; the verses
are counted from 1 within each Greek psalm (the KJV's psalm titles stay, unnumbered), and a
line marks where a second Hebrew psalm begins. A note under the heading says what the
psalm is in their own numbering, with a link to it (`?numbering=hebrew`, kept while
reading the Psalms).

### The reader (1.4.0)

The Bible page is a reader: a toolbar that stays at the top while reading, over the text.

- **‹ Romans | Ch 8 ›**: the previous and next chapter (also the ← and → keys), and between
  them the book menu (the books by section; a book opens its chapter numbers in place) and
  the chapter menu (1.4.9): every chapter of the book being read, the current one marked,
  a dot where the Fathers comment. The Psalms in the Greek numbering are grouped by
  kathisma (Kathismas::all, so an edited division shows here too). With the menu open,
  typing a number jumps to it (`1`, `1 1 8`) and the arrow keys move round the grid. A book
  of one chapter shows just its number. Typing a bare number in Go to (`118`) opens that
  chapter of the book being read.
- **Bible** (translation) and **Compare** (a second translation beside it), keeping the place.
- **Go to**: type a reference — `Rom 8:28`, `1 Cor 13:4-7`, `jn 3`, `Ps 50`, `3 Kings 3`,
  `Neh 5` (in Brenton: Esdras II 15), or `8:28` in the book being read — and press Enter:
  the chapter opens with the verses highlighted. It reads each Bible's own book names
  first ("1 Kings" is 1 Samuel in the Douay-Rheims), then the standard names and the usual
  abbreviations, and says what it will open as you type. `/` puts the cursor there.
- Chapters load in place (assets/bible.js, REST `prayer-rule/v1/bible/view` and
  `bible/goto`); every chapter keeps its own address, so links, bookmarks, the Back button
  and search engines work as before. Without JavaScript every control is a plain link and
  Go to works through `/bible/?go=Rom+8:28`.
- On phones and tablets (up to 900 px wide, or any screen under 600 px tall) the toolbar
  slides out of sight while you scroll down to read, and comes back as soon as you scroll
  up, at the top of the reader, after Go to, and while one of its menus is open (1.4.8).
- Another plugin can show the reader on its own page with `BiblePages::embed()` (1.6.1; Homepage Bar
  does). There it leaves the page's address, title and Back button alone.
- `/bible/` opens on Matthew 1 in the KJV the first time (BiblePages::START), and after that
  where the reader last was (remembered in their browser).

A book has one address whatever the translation (`/bible/dra/1-samuel/` is the
Douay's "1 Kings"), so the translation switch keeps your place; chapters numbered
differently are matched through the commentary mapping (Brenton's Esdras II 15 ↔
Nehemiah 5; the KJV's own Psalm 51 ↔ Psalm 50). Side by side, two chapters numbered alike are shown verse
beside verse (Brenton's extra verses such as 3 Kings 2:35a get a row of their own);
where the numbering differs (the Psalms between the Hebrew and Greek numbering,
Daniel 3 with and without the Song of the Three) each runs on in its own column.

Under the text: the works with commentary on the chapter, each to its page; beside the
heading, "Commentary" opens it in the pop-up (Patristic Commentary plugin, as on the
Daily Rule). Who may read: Settings → Who may read, as for the reading page.

The addresses work even when the site's stored rewrite rules lack them: a request
under the page is read on the `request` filter (as Patristic Commentary 0.1.1 does).
Files: includes/class-bible-map.php (addresses, matching places), class-bible-pages.php
(routing, titles), class-bible-render.php (HTML and CSS).

### What has been read (1.8.0)

Under each chapter "Mark as read" marks it; opening a chapter never does. The book menu and the list
of books show how much of the whole, of each part and of each book has been read (✓: all of it), and
the chapter numbers read are tinted. A book's page can mark the whole book at once. "Start again",
beside the whole count and under the last chapter read, clears everything after asking.

A member's marks are kept with the account (user meta `prayer_rule_bible_read`), not encrypted and
shown on no admin screen; they are in Tools → Export / Erase Personal Data. A visitor's are kept in the
browser and added to the account at the first visit after logging in. They are apart from the
encrypted record of the daily Scripture reading, which does not mark chapters here.

What is kept is the text's place in the King James, with the Psalms as in the Greek, so a chapter read
in one Bible is read in the others however they number it (BibleProgress::places; Brenton's
Jeremiah and Proverbs in the Greek order included). A chapter that holds two places counts when both
are read: the Douay-Rheims' Daniel 3 needs the KJV's Daniel 3 and the Song of the Three. The whole is
counted for the Bible being read; the KJV's Apocrypha is counted apart and is not needed for it.
Files: includes/class-bible-progress.php, assets/bible-progress.js. The page's HTML is the same for
every reader, so a page cache does no harm.

## In the admin (Prayer Rule menu)

- **Prayers** – texts written on the site, each with a *short name*
  (e.g. `vespers-beginning`) used by orders. Red lettering (#921a0a):
  paragraph style *Prayer* (red first letter), paragraph style *Rubric*
  (all red), and the *Red* button for words such as bows or the speaker.
- **Orders** – a service's opening and ending, one item per line: a
  prayer's short name, `psalm 50`, and `rule` where the member's kathismas
  or ladders are read (`rule first-hour` for the 1st Hour inside Matins),
  `dismissal` for the day's dismissal, `additions` for the daily additions, `> Lord, have mercy. (12 times)` for
  a short line said as written, and `! …` for a rubric.
  Inside a prayer, `[psalm 50]` gives the psalm in the reader's translation,
  and a line `[zapev god-bearer]` (also `trinity`, `resurrection`,
  `cross-resurrection`, `angels`, `forerunner`, `cross`, `apostles`,
  `nicholas`, `all-saints`, `departed`, `feast`, `saint`) gives a zapev:
  `feast` and `saint` follow the date.
  After a line, `[bow]` shows "(prostration)" or "(bow)" (a waist bow) as
  the day requires: waist bows on Saturdays and Sundays (not Great
  Saturday), on great feasts and feasts with a vigil or polyeleos, in the
  twelve days after the Nativity and from Pascha to All Saints; in Holy Week
  from the Hours of Great Wednesday the service has waist bows while the
  openings and the rule stay to the ground; Vespers and Compline read on a
  Sunday or feast evening begin with waist bows. `[bow entrance]`,
  `[bow departing]`, `[bow rule]` and `[bow great]` (always "great
  prostration") mark the other kinds; `[bow 3]` gives "(three prostrations)", and `[bow thrice]`
  after a short prayer said three times gives "(thrice, with prostrations)".
- **Services** – the six services (Vespers, Compline, Midnight Office,
  Matins with the 1st Hour, Hours, Cell Rule): which order each uses, the
  suggested amounts, and the prayers inside the rule (after each stasis,
  after each kathisma in Great Lent, with the ladders).
- **Dismissals** – which dismissal ends each service on each day of the
  week, and which daily additions follow the kathismas (the day begins at
  sundown: Sunday Vespers is read on Saturday evening); and the list of
  feast dismissals, which take the weekday one's place on their days. In a
  dismissal, `[saint]` stands for the saint of the day.
- **Fasting** – the fasting periods of the year, with the line shown for
  each day of the week (editable) and links to the rule texts.
- **Saints** – the saint each day's dismissal names, taken from the
  Orthodox Liturgical Calendar plugin (its highest-ranked commemoration,
  worded for the dismissal), with the wording editable per church date.
  The calendar itself is never changed; without it, dismissals say
  "Saint N.". Also the saint's zapev for each date: the Home Ustav's where
  it gives one, otherwise made from the saint's name after the General
  Menaion ("O holy martyr N., pray to God for us"), editable per date.
- **Kathismas** – the twenty kathismas and their stases, editable.
- **Preview** – any service on any date (the day of the week, Great Lent,
  the saint, the feast and the fast follow from the date), with any portion
  and translation.
- **Settings** – who may use it, the default translation, Coverdale's
  colons, verse numbers, and the hour from which the reading page opens on
  the next day.

## Making the plugin zip

```
cd ~ && rm -f prayer-rule.zip && zip -r prayer-rule.zip prayer-rule \
  -x 'prayer-rule/.git/*' 'prayer-rule/sources/*' 'prayer-rule/tools/*' \
     'prayer-rule/*/__pycache__/*'
```

## Texts and their licences

The plugin's code is GPL (below). The texts it carries are not all:

- Coverdale (1662 Book of Common Prayer), the King James Version,
  Douay-Rheims and Brenton's Septuagint are in the public domain.
- **Wycliffe's Bible with Modern Spelling** is copyright © 2001, 2010, 2011,
  2012, 2013, 2015 Terry Noble, and is used under the Creative Commons
  Attribution-NonCommercial-NoDerivatives 4.0 licence
  (https://creativecommons.org/licenses/by-nc-nd/4.0/), from eBible.org
  (engwyc2017). It may be shared only with that notice, not for profit, and
  without changing its words or punctuation. The plugin shows the notice
  under the psalms and chapters whenever this translation is read, does not
  alter its text (Coverdale's colon setting does not apply to it), leaves
  out the psalm titles and gives the psalms the Greek numbering. Anyone
  reusing this plugin may not sell it, or use the text commercially,
  without Terry Noble's permission. It is in `data/psalter.json`
  ("wycliffe") and `data/bible-wyc.json.gz`, built by:

      python3 tools/fetch_bibles.py
      python3 tools/build_bibles.py
      python3 tools/build_psalter.py

## License

GPL-2.0-or-later. See LICENSE.
