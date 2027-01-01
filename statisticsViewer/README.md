# statisticsViewer

<img src="../documentation/icons/statisticsviewer.svg" alt="" height="120" align="right" />

Ready-made statistics for [Providence (CollectiveAccess)](https://collectiveaccess.org).

Each report is a **stored SQL query**, declared in an XML file, shown as a table
with a chart and a CSV export. Curators pick a report from the home page of the
plugin (Tools → Statistics); they never write SQL themselves.

Reports are grouped into *universes*, one XML file per universe. The plugin ships
six of them: objects, loans, entities, places, media and data-entry activity.

## Install

1. Symlink this folder into `app/plugins/statisticsViewer/` of your Providence install.
2. Grant the action "Can use the statistics" to the roles that should see the
   menu entry (Manage → Access control → Roles).

Nothing is loaded from another host: DataTables (tables) and Chart.js (charts)
are shipped in `assets/`, each with a note on how to update it.

## Configuration

`conf/statisticsViewer.conf` holds the defaults; a file
`conf/local/statisticsViewer.conf` overrides it key by key.

| key | meaning |
|---|---|
| `enabled` | `0` switches the plugin off |
| `menu` | `idc_tools` (shared "Tools" menu) or `statisticsViewer_menu` (top-level menu) |
| `universes` | universes shown, in order; an empty list shows every file found |
| `local_reports_folder` | folder of the reports of the site (default `conf/local/reports`) |
| `default_chart_type` | chart of a report that names none |
| `max_rows` | upper limit of the rows of a report |
| `csv_separator` | separator of the CSV export |
| `client_reports` | reports written in PHP for one site, added to the home page |

## Declaring a report

To add or change reports without touching the plugin, put an XML file in
`conf/local/reports/`: a new name adds a universe (list it in `universes`), the
name of a shipped file replaces that file.

```xml
<statistics>
  <title>Objects</title>
  <statistics_group>
    <title>Creations</title>
    <statistic>
      <id>2</id>
      <title>Objects created per month</title>
      <comment>Shown above the results.</comment>
      <sql>select monthname(from_unixtime(cl.log_datetime)) as `Month`, count(distinct cl.logged_row_id) as `Creations`
           from ca_change_log cl
           where cl.logged_table_num = ^TABLENUM(ca_objects) and cl.changetype = 'I'
             and year(from_unixtime(cl.log_datetime)) = ^year
           group by month(from_unixtime(cl.log_datetime)), monthname(from_unixtime(cl.log_datetime))</sql>
      <parameter><name>year</name><label>Year</label><type>year</type><default>current</default></parameter>
      <columns>Month,Creations</columns>
      <total_columns>Creations</total_columns>
      <charting>column</charting>
      <charting_columns>Month,Creations</charting_columns>
    </statistic>
  </statistics_group>
</statistics>
```

| tag | meaning |
|---|---|
| `id` | identifier, unique within the file (letters, digits, `_`) |
| `title`, `comment` | heading and explanatory text |
| `sql` | one `select` query; the column aliases are the table headers |
| `parameter` | a value asked to the user: `name`, `label`, `type` (`year`, `integer`, `date`, `text`), `default` (`current`, `current-1`, `today` or a value) |
| `columns` | columns shown, in order (all of them when empty) |
| `total_columns` | columns summed in the last row |
| `charting` | `pie`, `column`, `bar`, `line`, `area`, `step` or `none` |
| `charting_columns` | the column naming the marks, then the measured column(s) |

Markers in the SQL:

- `^TABLENUM(ca_objects)`: number of a table, so that no number is written by hand;
- `^LOCALE`: `locale_id` of the language of the user, to read the labels of list items;
- `^name`: value of the parameter `name`. It reaches the database as a bound
  value, never pasted into the query.

Month and day names come out in the language of the interface.

## Limits to know

- The SQL reads the tables directly: the access rules of CollectiveAccess (type
  restrictions, access per record) do not apply. Keep to counts and give the
  right to the roles meant to see them.
- Only a single `select` (or `with … select`) is run. This guards against a
  careless file; whoever can write the files can already read the database.
- A pie shows at most eight slices: the smallest ones are folded into "Other".

## Reports of one site written in PHP

`controllers/EnsadController.php` and `views/ensad/` keep the reports written for
the ENSAD Matériauthèque as they were. They are reachable only when
`client_reports` lists them.

## Technical details

- **Hooks:** `hookRenderMenuBar` (menu entry), `hookRenderWidgets` (left column).
- **Controller:** `StatisticsController` (`Index`, `Show`, `Csv`).
- **Classes:** `StatisticsViewerCatalog` (reads the XML), `StatisticsViewerQuery`
  (markers, parameters, execution), `StatisticsViewerConfig`.
