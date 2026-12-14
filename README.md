# LibraLoan

LibraLoan is a university library pilot built with Laravel, PHP, Blade and Bootstrap. The localhost website stores its data in MariaDB/MySQL. phpMyAdmin provides the database management interface.

## Run on XAMPP

Start Apache and MySQL Database in XAMPP. The project connects to XAMPP MySQL on `127.0.0.1:3306`. Manage its `libraloan` database at http://localhost/phpmyadmin/.

On a new installation, create the `libraloan` database and its database user in phpMyAdmin, then enter the connection details in `.env`. To create the tables, load the sample catalog, and start the website, run these commands from the project directory.

```sh
php artisan migrate --seed
php artisan serve
```

Open http://127.0.0.1:8000. Create the first administrator with `php artisan library:create-admin admin@libraloan.local` after migration. Public sign-up creates student accounts.

## Demonstrate lending and holds

- Choose **Student**, check out the single-copy title *Algorithms in the Wild* with barcode `LL-002-01`, and view the due date in **My loans**.
- Choose **Staff**, search for *Algorithms in the Wild*, and place a hold on its unavailable copy. **My holds** shows the anonymous queue position.
- Choose **Librarian** and return the copy by barcode at the **Library desk**. The first eligible hold becomes ready for 72 hours. The borrower can collect the reserved copy from **My holds**.
- The librarian can import the sample CSV, manage copies and loan rules, record partial fine payments and waivers, and view weekly demand. **Admin** can review audit records. Staff can reserve equipment for dates. Members can save titles and revoke reading-list share links.

| Borrower / item | Loan days | Renewals | Open limit | Fine per day |
| --- | ---: | ---: | ---: | ---: |
| Student / book | 14 | 3 | 5 | 0.250 JOD |
| Staff / book | 28 | 3 | 10 | 0.200 JOD |
| Staff / equipment | 7 | 1 | 2 | 1.000 JOD |

The draft pilot blocks new borrowing above 5 JOD. Fines accrue at each Asia/Amman calendar-day boundary after the due date. Renewal preserves any accrued late charges. Rules are copied onto a loan at checkout. The demand report counts loans and holds created during the selected Amman week, unserved holds at its cutoff, and the share of that week’s loans overdue by the cutoff. The rule matrix and rounding convention are academic assumptions for sponsor review.

The session-authenticated JSON API uses the routes from the project plan. Send a valid `X-CSRF-TOKEN` from the signed-in session with write requests. Run `php artisan route:list --path=api` for the route list and `php artisan schedule:list` for expiry, fine, notice, and retention jobs.

## Verification and operations

Create a separate `libraloan_test` SQL database and give the testing user access before running `php artisan test --compact`. The feature suite refreshes only that test schema. Use a disposable database for browser fixtures and set `LIBRARY_TEST_ADMIN_EMAIL` and `LIBRARY_TEST_PASSWORD` to its administrator credentials before running the Playwright suite.

Use phpMyAdmin **Export** or `mariadb-dump` to back up the SQL database and rehearse recovery in a separate schema. Start `php artisan schedule:work` to process hold expiry, fines, and notices.

## Academic disclosure

OpenAI Codex assisted with converting the Phase 1 plan into the application, fixtures, infrastructure and automated tests. The project team should record its own review, approvals and observed results in the Phase 2 submission.

## Local verification results

The 23-test backend suite passed against MariaDB with 225 assertions. The SQL transfer preserved the user, title, copy, loan, hold, notice, audit and reading-list records.
