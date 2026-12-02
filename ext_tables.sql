#
# Raw tracking table — one row per page delivered to a bot.
# format is "html" or "markdown". The default covers rows written before
# HTML deliveries were counted, which were all Markdown.
# cdn names the CDN or caching proxy the request came through, if any.
#
CREATE TABLE tx_ai_bot_tracker_count (
	page int(11) DEFAULT 0 NOT NULL,
	bot_name varchar(100) DEFAULT '' NOT NULL,
	bot_type varchar(50) DEFAULT '' NOT NULL,
	timestamp int(11) DEFAULT 0 NOT NULL,
	language varchar(10) DEFAULT '' NOT NULL,
	country varchar(10) DEFAULT '' NOT NULL,
	format varchar(10) DEFAULT 'markdown' NOT NULL,
	cdn varchar(20) DEFAULT '' NOT NULL,

	KEY page (page),
	KEY page_time (page, timestamp),
	KEY bot_name (bot_name),
	KEY bot_type (bot_type),
	KEY timestamp (timestamp),
	KEY country (country)
);

#
# Hourly aggregated hit counts
# Raw data older than 8 days should be aggregated here
#
CREATE TABLE tx_ai_bot_tracker_hourly (
	page int(11),
	hour int(11),
	hits int(11) DEFAULT 0,
	PRIMARY KEY (page, hour),
	KEY page (page),
	KEY hour (hour)
);

#
# Daily aggregated hit counts
# Hourly data older than 32 days should be aggregated here
#
CREATE TABLE tx_ai_bot_tracker_daily (
	page int(11),
	day int(11),
	hits int(11) DEFAULT 0,
	PRIMARY KEY (page, day),
	KEY page (page),
	KEY day (day)
);

#
# Monthly aggregated hit counts
# Daily data older than 400 days should be aggregated here
#
CREATE TABLE tx_ai_bot_tracker_monthly (
	page int(11),
	month int(11),
	hits int(11) DEFAULT 0,
	PRIMARY KEY (page, month),
	KEY page (page),
	KEY month (month)
);

#
# Hourly aggregated dimension stats (EAV-style)
# Tracks bot_name, bot_type, country, language, format, cdn per hour
#
CREATE TABLE tx_ai_bot_tracker_hourly_stats (
	dimension varchar(20) DEFAULT '' NOT NULL,
	value varchar(100) DEFAULT '' NOT NULL,
	site_root int(11) DEFAULT 0,
	hour int(11),
	hits int(11) DEFAULT 0,
	PRIMARY KEY (dimension, value, site_root, hour),
	KEY hour (hour),
	KEY site_root (site_root)
);

#
# Daily aggregated dimension stats
# Rolled up from hourly stats
#
CREATE TABLE tx_ai_bot_tracker_daily_stats (
	dimension varchar(20) DEFAULT '' NOT NULL,
	value varchar(100) DEFAULT '' NOT NULL,
	site_root int(11) DEFAULT 0,
	day int(11),
	hits int(11) DEFAULT 0,
	PRIMARY KEY (dimension, value, site_root, day),
	KEY day (day),
	KEY site_root (site_root)
);

#
# Monthly aggregated dimension stats
# Rolled up from daily stats
#
CREATE TABLE tx_ai_bot_tracker_monthly_stats (
	dimension varchar(20) DEFAULT '' NOT NULL,
	value varchar(100) DEFAULT '' NOT NULL,
	site_root int(11) DEFAULT 0,
	month int(11),
	hits int(11) DEFAULT 0,
	PRIMARY KEY (dimension, value, site_root, month),
	KEY month (month),
	KEY site_root (site_root)
);
