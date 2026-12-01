# San Isidro College website

The public website of San Isidro College and the admin used to publish it. The college-wide Main site and each Department's page are edited by the people responsible for them.

## Language

### Organisation

**Department**:
A college or academic division of San Isidro College that has its own public page and its own content.
_Avoid_: school, division, unit

**Main site**:
The college-wide content that belongs to no Department: the home page and everything shown there.
_Avoid_: landing page, global, root

**Department page**:
The public page at a Department's own address. It shows the Department's landing page, or a default layout while none is assigned.
_Avoid_: department site, microsite

**Page**:
A public page whose content is one Block document, which may hold Data Blocks. It belongs to the Main site or to one Department, has its own address, and is a Draft or Published.
_Avoid_: static page, page builder page

**Home page**:
The Main site Page shown at the site's own address. One Page holds this role at a time; without one, the site shows a default layout until the next deploy creates one.
_Avoid_: landing page, front page, index

**Department landing page**:
The Page of a Department shown at the Department's own address. One Page per Department holds this role at a time.
_Avoid_: department home, department hero, landing page (on its own: say which Department's)

**Root page**:
The Home page or a Department landing page: the Page a scope always keeps. It stays Published and in its scope and cannot be deleted; another Page of the same scope can take its role over, and the old one becomes an ordinary Page.
_Avoid_: index page, main page, system page

**Page view**:
One load of a public page by an anonymous visitor, recorded for the Analytics screen. Signed-in staff and browsers asking not to be tracked are not counted.
_Avoid_: hit, impression

**Visitor**:
One browser, known by a random ID it keeps (not a cookie, not a person). A returning visitor is one whose ID existed before their current Session began.
_Avoid_: user (a User signs in to the admin)

**Session**:
A visitor's run of page views with no gap longer than 30 minutes.
_Avoid_: visit (on its own), sign-in session

**Bounce**:
A Session with a single page view. The bounce rate is bounces divided by Sessions.
_Avoid_: exit

**AI writing**:
Drafting or rewriting Rich content with an AI provider from the editor. A Superadmin sets the provider and its key; the AI button shows only while it is set up and switched on. Everything it writes is checked like a save and can be undone.
_Avoid_: AI generator, chatbot

**Anchor ID**:
An optional name given to one Block of a Rich content document, printed as its HTML `id`, so a link to `#name` scrolls to it.
_Avoid_: bookmark, slug (a slug is part of an address)

**Custom HTML**:
A Block whose HTML is printed as written. Only a Superadmin adds or changes one.
_Avoid_: embed code, raw block

**Media library**:
The images uploaded earlier into Rich content, offered by "Choose from uploads" for reuse in another Block.
_Avoid_: gallery (an Album is a Block), assets

**Draft**:
A Page that only its editors can see, in the admin preview. Its public address answers "not found" and Navigation links to it are hidden until it is Published.
_Avoid_: hidden page, unpublished page (a Hidden post is a different rule)

**Page editor**:
The admin screen that edits one Page: its details and its one Block document.
_Avoid_: page builder, site builder

### People

**User**:
A person who signs in to the admin.
_Avoid_: account, admin, administrator

**Password login**:
The email-and-password way a User signs in, kept as one stored password hash. Changing or resetting it ends the User's other sessions.
_Avoid_: credentials, credential account, login

**Superadmin**:
A User who can work on the Main site and on every Department. There is always at least one: the last Superadmin cannot be deleted or changed to a Department user.
_Avoid_: admin, owner

**Department user**:
A User who can work only on the one Department they belong to.
_Avoid_: editor, department admin

**Member**:
A person shown in a Department's Org chart. A Member is not a User and cannot sign in.
_Avoid_: staff, employee, person

**Org chart**:
The reporting hierarchy of the Members of one Department. The Org chart Block shows the Org chart of its Page's own Department, of a chosen Department, or a custom chart: People typed into the Block, who are not Members.
_Avoid_: member tree, organisation tree, staff list

**Manager**:
The Member another Member reports to. A Member has at most one Manager, and that Manager is in the same Department.
_Avoid_: parent, supervisor

**Direct report**:
A Member whose Manager is a given Member.
_Avoid_: child, subordinate

### Content

**Post**:
A dated piece of news published on the Main site or for one Department, written by a User. Its author can be hidden, in which case the Post is attributed to the college.
_Avoid_: news item, entry, story

**Post type**:
The kind of Post: Article, Event or Announcement.
_Avoid_: category

**Event**:
A Post about something that happens between a start date and an end date.
_Avoid_: activity, calendar entry

**Featured post**:
A Post that its editors have marked for extra prominence.
_Avoid_: pinned, highlighted

**Hidden post**:
A Post that its editors have left out of every public list: News & Events, the home page, Department pages, the RSS feed, the sitemap and related Posts. Its own page still opens by its link, marked noindex.
_Avoid_: draft, unpublished, archived

**Highlight image**:
The lead image of a Post.
_Avoid_: cover, thumbnail, banner

**Image variant**:
A smaller WebP copy of an uploaded image, stored next to the original: 640 px for a Highlight image (Post cards and the Post hero), 960 px for a Slide photo.
_Avoid_: thumbnail, resized image

**Rich content**:
Formatted body text for a Post or a Page. It is either a Block document or Legacy Markdown.
_Avoid_: body, HTML, markup

**Block document**:
Rich content made of an ordered list of Blocks.
_Avoid_: JSON content, page builder content

**Block**:
One typed piece of a Block document, such as a heading, a paragraph or an image.
_Avoid_: element, widget, section (the page parts before Pages held one document), hero section, panel

**Block type**:
The kind of a Block (heading, image, album, video…). Everything about one Block type is defined in one place.
_Avoid_: widget type, element kind

**Data Block**:
A Block of a Page's document that prints site data the Page does not store: a Banner, Carousel, Post list, Download list, Org chart or Department cards. Only a Page may hold one.
_Avoid_: section, widget

**Editing session**:
One editor's working state on a Block document: its Blocks, undo history, selection and the content to save.
_Avoid_: editor state, draft

**Legacy Markdown**:
Rich content written in Markdown before Block documents existed.
_Avoid_: old content, plain content

**Excerpt**:
A short plain-text summary of a Post, taken from its stored plain text (the `searchText` kept in step with its Rich content), never from parsing the content, except for a Post with no stored plain text yet.
_Avoid_: preview, snippet, teaser

**Carousel**:
The rotating sequence of Slides at the top of the Main site or of a Department page. Its Slides are edited in the Carousel Block of a Page, in the page editor: the Main site's on a Main site Page, a Department's on that Department's Page.
_Avoid_: slider, gallery

**Slide**:
One picture in a Carousel, optionally with an Overlay and a Background video. A Slide belongs to the Main site or to one Department, and it can also be shown on the Main site.
_Avoid_: carousel item, banner

**Overlay**:
The designed text, buttons and images placed on top of a Slide's picture.
_Avoid_: caption, design

**Layer**:
One positioned piece of an Overlay, such as a heading, a button or an image.
_Avoid_: element, object

**Mobile layout**:
How a Slide looks on a phone: a taller 4:5 frame in which each Layer is stacked automatically, or placed, resized or hidden by hand. The designer edits it with its Desktop/Mobile switch.
_Avoid_: responsive version, small-screen mode

**Legacy Slide**:
A Slide saved before the designer existed: it has only a title, subtitle and link, no Overlay. It is shown as Layers converted from those fields; saving it in the designer stores them as an Overlay.
_Avoid_: old slide, classic slide

**Background video**:
A muted, looping video, either uploaded or from YouTube, that plays behind the Layers of a Slide. The Slide's picture stays as its poster while the video loads and for visitors who prefer reduced motion or save data.
_Avoid_: hero video, movie

**Navigation link**:
An entry in the site header menu. It may hold one level of nested Navigation links.
_Avoid_: menu item, nav item

**Default menu**:
The header menu of Home, Departments, News & Events, Downloads and Contact. Visitors see it while no Navigation links are stored, and a Superadmin can then create it as Navigation links, all at once or not at all.
_Avoid_: fallback menu, standard nav

**Footer**:
The band at the bottom of every public page: the tagline, the contact details (address, email, phone, social links), the Departments column, the Quick links and the copyright line. A Superadmin edits it on the Footer screen; the same contact details appear on the contact page and in search results.
_Avoid_: site footer settings, bottom bar, contact settings

**Quick links**:
The Footer's column of links, at most 12. A Quick link that targets a Page follows the Page's address and is hidden while the Page is a Draft or after it is deleted.
_Avoid_: footer links, footer menu, Navigation links (those are the header menu)

### Downloads

**Download**:
A public file offered on the site, such as a form, a handbook or a report, uploaded by a User.
_Avoid_: attachment, document, upload

**Directory**:
A named group of Downloads that belongs to the Main site or to one Department. A Download stored without one is in the Directory General.
_Avoid_: folder, category

**Tag**:
A free-text label on a Download that helps visitors find it.
_Avoid_: keyword, label

**File kind**:
The broad family of a Download file: PDF, document, spreadsheet, image, archive or other.
_Avoid_: file type, format, MIME type

**Pending upload**:
A file (a Download file or a video) that a User uploaded straight to storage under a server-issued key and has not yet attached to a record. It is claimed once, by that User, within an hour; the key then belongs to whatever content stores it. An expired Pending upload only loses its record: the file stays until the storage cleanup finds nothing referencing it.
_Avoid_: draft upload, temp file

### Admin

**Admin scope**:
The slice of content a User is working on in the admin: All, Main, or one Department. A Department user's Admin scope is always their own Department.
_Avoid_: filter, context, workspace

**Main scope**:
The Admin scope that covers only Main site content.
_Avoid_: global scope, no department
