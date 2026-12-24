<?php
// Elenca contesto e msgid di un file .po/.pot, ordinati. Con "translated" salta le voci vuote o fuzzy.
$only    = 'translated' === ( $argv[2] ?? '' );
$entries = preg_split( '/\R{2,}/', trim( (string) file_get_contents( $argv[1] ) ) );
$ids     = array();
foreach ( $entries as $entry ) {
	preg_match_all( '/^(msgctxt|msgid|msgid_plural|msgstr(?:\[\d\])?) ((?:"(?:[^"\\\\]|\\\\.)*"\R?)+)/m', $entry, $m, PREG_SET_ORDER );
	$row = array();
	foreach ( $m as $part ) {
		$row[ $part[1] ] = preg_replace( '/"\R"/', '', trim( $part[2] ) );
	}
	if ( empty( $row['msgid'] ) || '""' === $row['msgid'] ) {
		continue;
	}
	$values = array_filter( $row, static fn( $key ) => str_starts_with( $key, 'msgstr' ), ARRAY_FILTER_USE_KEY );
	if ( $only && ( in_array( '""', $values, true ) || preg_match( '/^#,.*fuzzy/m', $entry ) ) ) {
		continue;
	}
	$ids[] = ( $row['msgctxt'] ?? '' ) . '|' . $row['msgid'] . '|' . ( $row['msgid_plural'] ?? '' );
}
sort( $ids );
echo implode( "\n", $ids ), "\n";
