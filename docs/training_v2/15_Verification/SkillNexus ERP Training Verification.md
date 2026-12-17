# SkillNexus ERP Training Kit V2 verification

Source reviewed: commit `6b534d1` on main.

Application version remains `1.0.12+21`. Android package remains `com.codevizor.skillnexus`.

Training Kit V1 was not overwritten.

## What was opened

- Microsoft Word 16 exported all 81 manuals to PDF.
- The two payroll manuals were exported again after the example table was kept on one page.
- Microsoft PowerPoint opened the Marathi complete presentation (41 slides) and exported slides 1, 4, and 22 to PNG.
- Microsoft Excel opened the demonstration workbook (3 sheets).

## Pages inspected as rendered images

- Marathi complete manual, cover and sign-in page. Devanagari shaping is readable. The login screenshot is embedded with numbered callouts.
- Marathi payroll manual, salary rules and the calculator table. All 14 examples are visible, including joined on day 16, exited on day 15, revision, advance recovery 2000, and configured PF 1800. The footer does not cover the last row.
- Marathi notification manual, cover and Finance inbox screenshot. The captured notice says “Salary payment pending” and does not show an amount.
- English payroll manual, attendance-correction rules and the November Payroll Management screenshot.
- Marathi presentation slide “साइन इन”. Devanagari bullets are shaped and not clipped. The slide has empty space under three bullets. That is a short content slide, not overlapping text.

## Checks that were not completed

- Every PDF page was not opened one by one. The rendered sample above is the visual check.
- Poppins is requested in the documents. Marathi text uses Nirmala UI for complex script. If Poppins is not installed, Word substitutes a Latin font. The inspected pages remained readable.
- No Android phone or emulator was connected. Mobile screenshots were not taken. Push delivery to a handset was not verified.
- The demonstration workbook was not produced by clicking Excel inside payroll. It is labeled as a demonstration sample built from PayrollCalculator and from the signed-in Monthly Salary Register row.

## Observed application behavior, not changed

- Payroll section links on the web page appear as one tight line.
- The salary-payment grid is tight at a normal desktop width.
- Finance recent-payment labels on the dashboard run together.
- The Admin expense list in this demonstration database was empty, while the Center Manager home showed 1 pending expense approval and 1 pending admission.
