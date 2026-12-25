# forUs

forUs is a couple based online together app that allows long distance relationship to sustain and strengthen their love. It features in-built timer settings to start focus sessions along with your couple, and work together towards making a clear future. It also enables each other to add tasks for their partner ahead of time, so that when they start their day, they know what to do, and when to. It keeps them in sync and making their love and relationship grow stronger.

## Technology Used

- HTML, CSS, JavaScript(Vanilla + Three.js)
- Backend (PHP + MySQL) + browser LocalStorage

## How it Works ?

- It starts with a login, where an individual enters their email and device. Authentication uses a shared question and answer known to the couple.
- After login, it creates a unique 6 alpha numeric identity code for every individual, sharing this identity code, allows two different account to become a couple. One account can be a couple with only one account at a time. Once the two have created their account, and shared the couple code, then the two apps sync into each other, and the couples are marked as booked, so nobody else can use their couple code.
- Once in zing (as is called when the user couple up on the app), the app features a home screen, with a clean UI, dark and minimalist, Groww inspired UI. It features a list of the tasks that has been assigned to the couple, together or at individual level, then the couple can click one one and hit start, which turns the focus mode on, so the clock keeps running until the couple stops it. Once one of the couple starts it will be visible to the other couple as well, they can join in on that same timeline with their different task, or they both can perform a couple task together.
- It features built-in analytics section to display the times that they have spent together doing what, on a daily, weekly and monthly basis. It also features a data export, to all the data out and reset everything. It also features data import to import JSON.
- It will create all of the network endpoints, and jot them down in a separate Connections.md file, with the return type and other parameters. 

## PHP and MySQL deployment

The PHP API lives in `backend/api.php`, and the database schema is in `SCHEMA.sql`. For InfinityFree, create a MySQL database, add the assigned credentials to `backend/config.local.php`, and upload this project into `htdocs`. The API creates missing tables automatically on its first request. The frontend calls `./backend/api.php` on the same site. The PWA manifest and service worker cache the app shell for offline opening; data changes still need a network connection. See [Connections.md](Connections.md) for the endpoint contract and deployment steps.

## UI Requirements

forUs will have a clean, modern, minimalist dark UI, with serif fonts. It will not feature hamburger menu, but rather a bottom menu, and glassmorphism, forms the base of it. Also it features 3d interactions and animations.
