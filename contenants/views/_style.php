<?php /** Styles shared by the screens of the plugin */ ?>
<style>
.ctPage { padding: 10px 20px 40px 20px; }
.ctPage h1 { font-size: 20px; margin: 0 0 4px 0; }
.ctPage h2 { font-size: 15px; margin: 28px 0 8px 0; }
.ctPage .ctMuted { color: #666; font-size: 12px; }
.ctPage .ctIntro { color: #444; max-width: 780px; margin: 6px 0; }
.ctPage .ctMessage { margin: 12px 0; padding: 9px 12px; background: #eef7f0; border-left: 4px solid #2e7d32; border-radius: 3px; font-size: 13px; }
.ctPage .ctForm { display: grid; align-items: end; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 12px 16px; max-width: 900px; margin: 12px 0; padding: 14px; background: #f4f4f4; border-radius: 3px; }
.ctPage .ctForm label { display: block; font-size: 12px; color: #444; margin-bottom: 3px; }
.ctPage .ctForm .ctWide { grid-column: 1 / -1; }
.ctPage input[type=text], .ctPage input[type=number], .ctPage select { box-sizing: border-box; width: 100%; padding: 5px 6px; border: 1px solid #bbb; border-radius: 3px; font-size: 13px; }
.ctPage .ctButton { display: inline-block; border: 0; border-radius: 3px; background: #1b6f7a; color: #fff; padding: 7px 14px; font-size: 13px; cursor: pointer; text-decoration: none; }
.ctPage .ctButton.ctLight { background: #fff; color: #1b6f7a; border: 1px solid #1b6f7a; padding: 4px 10px; font-size: 12px; }
.ctPage table { border-collapse: collapse; width: 100%; max-width: 1000px; }
.ctPage th { text-align: left; font-size: 12px; color: #555; border-bottom: 2px solid #ccc; padding: 6px 8px; }
.ctPage td { border-bottom: 1px solid #e3e3e3; padding: 6px 8px; vertical-align: middle; font-size: 13px; }
.ctPage .ctSearch { display: flex; gap: 8px; max-width: 520px; margin: 10px 0; }
.ctPage .ctTag { display: inline-block; padding: 1px 6px; border-radius: 3px; background: #eceff1; color: #455a64; font-size: 11px; }
.ctPage .ctWait { color: #b26a00; }
/* narrow screens: the number never breaks, the columns that repeat it or that can be read on the record are dropped */
.ctPage .ctNumber { white-space: nowrap; }
@media (max-width: 640px) {
	.ctPage { padding: 10px 12px 30px 12px; }
	.ctPage .ctNarrowHide { display: none; }
	.ctPage th, .ctPage td { padding: 6px 5px; }
}
</style>
