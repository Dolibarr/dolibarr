#!/bin/bash
# Recursively deduplicate file lines on a per file basis
# Useful to deduplicate language files
#
# Needs awk 4.0 for the inplace fixing command
#
# Copyright (C) 2016		Raphaël Doursenaud					<rdoursenaud@gpcsolutions.fr>
# Copyright (C) 2024		MDW							<mdeweerd@users.noreply.github.com>

# Syntax
if  [ "$1" != "list" ] && [ "$1" != "fix" ]
then
	echo "Scan alternate language files and remove entries found in parent file"
	echo "With 'fix all', the translation rate of each language is also printed (local count of values different from English)"
	echo "Usage: fixaltlanguages.sh (list|fix) (all|file.lang) [ll_CC]"
	exit 1
fi
if [ "$2" = "" ]
then
	echo "Scan alternate language files and remove entries found in parent file"
	echo "With 'fix all', the translation rate of each language is also printed (local count of values different from English)"
	echo "Usage: fixaltlanguages.sh (list|fix) (all|file.lang) [ll_CC]"
	exit 1
fi

ACTION=$1
LANGFILE=$2
LANG=$3
exit_code=0
# With 'fix all', a language directory with a translation rate lower than this percent is reported (its deletion is commented)
MINRATE=25
todelete=""
alternatives=""

# Print the translation rate (integer percent) of language dir $1: share of the en_US keys whose value,
# read into $1 or else into its parent language dir $2 (optional), is different from the English value.
translation_rate() {
	local langdir fic files=()
	for langdir in htdocs/langs/en_US "$2" "$1"
	do
		[ -n "$langdir" ] || continue
		for fic in "$langdir"/*.lang
		do
			[ -r "$fic" ] && files+=("$fic")
		done
	done
	awk '
	FNR == 1 { n = split(FILENAME, p, "/"); isen = (p[n-1] == "en_US"); f = p[n] }
	/^[ \t]*#/ || index($0, "=") == 0 { next }
	{
		i = index($0, "=")
		k = substr($0, 1, i - 1); v = substr($0, i + 1)
		gsub(/^[ \t]+|[ \t\r]+$/, "", k); gsub(/^[ \t]+|[ \t\r]+$/, "", v)
		if (isen) { en[f SUBSEP k] = v } else { tr[f SUBSEP k] = v }
	}
	END {
		for (k in en) { tot++; if ((k in tr) && tr[k] != en[k]) ok++ }
		print (tot ? int(100 * ok / tot) : 0)
	}' "${files[@]}"
}


if [ -r "$LANGFILE" ] ; then
	if [ "$LANG" = "" ] ; then
		LANG=$(basename "$(dirname "$LANGFILE")")
	fi
	LANGFILE=$(basename "$LANGFILE")
fi

# To detect
if [ "$ACTION" = "list" ]
then
	echo Feature not available
	exit_code=1
fi

echo "$ACTION $LANGFILE $LANG"

# To fix
if [ "$ACTION" = "fix" ]
then
	for dir in htdocs/langs/"$LANG"*/
	do
		dirshort=$(basename "$dir")

		# echo $dirshort

		aa="$(echo "$dirshort" | cut -d_ -f1)"
		bb="$(echo "$dirshort" | cut -d_ -f2)"
		export aa ; export bb
		aaupper=$(echo "$dirshort" | awk -F_ '{ print toupper($1) }')
		if [ "$aaupper" = "EN" ]
		then
			aaupper="US"
		fi
		if [ "$aaupper" = "EL" ]
		then
			aaupper="GR"
		fi
		if [ "${bb}" = "EG" ]
		then
			aaupper="SA"
		fi
		if [ "${bb}" = "IQ" ]
		then
			aaupper="SA"
		fi

		bblower=$(echo "$dirshort" | awk -F_ '{ print tolower($2) }')

		echo "***** Process language '${aa}_${bb}'"
		if [ "$aa" != "$bblower" ] && [ "$dirshort" != "en_US" ]
		then
			reflang="htdocs/langs/${aa}_$aaupper"
			echo "$reflang '${aa}_${bb}' != '${aa}_$aaupper'"

			# If $reflang is a main language to use to sanitize the alternative file
			if [ -d "$reflang" ]
			then
				if [ "${aa}_${bb}" != "${aa}_$aaupper" ]
				then
					echo "***** Search original in $reflang"
					echo "$dirshort is an alternative language of $reflang"
					echo "./dev/translation/strip_language_file.php '${aa}_$aaupper' '${aa}_${bb}' '$LANGFILE'"
					RESULT=$(./dev/translation/strip_language_file.php "${aa}_${aaupper}" "${aa}_${bb}" "$LANGFILE")
					changed=0
					for fic in htdocs/langs/"${aa}_${bb}"/*.delta ; do
						# No delta file found ('*' surely still present)
						if [ ! -r "$fic" ] ; then break ; fi
						f=${fic//\.delta/}
						if diff -q "$f" "$f.delta" >/dev/null ; then
							rm "$f.delta"
						else
							mv "$f.delta" "$f" ; changed=1 ; exit_code=1
						fi
					done
					[ "$changed" != "0" ] && echo "$RESULT"
					for fic in htdocs/langs/"${aa}_${bb}"/*.lang ;
					do f=$(wc -l < "$fic");
						#echo $f lines into file $fic;
						if [ "$f" = 1 ]
						then
							exit_code=1
							echo "Only one line remaining in file '$fic', we delete it";
							rm "$fic"
						fi;
					done
				fi
			fi
		fi

		# With 'fix all', measure the translation rate (English variants are excluded as their values equal English)
		if [ "$LANGFILE" = "all" ] && [ "$aa" != "en" ]
		then
			parentlang=""
			if [ "$dirshort" != "${aa}_$aaupper" ] && [ -d "htdocs/langs/${aa}_$aaupper" ]
			then
				parentlang="${aa}_$aaupper"
				alternatives="$alternatives $dirshort:$parentlang"
			fi
			rate=$(translation_rate "htdocs/langs/$dirshort" "${parentlang:+htdocs/langs/$parentlang}")
			echo "Translation rate of '$dirshort' is $rate%"
			if [ "$rate" -lt "$MINRATE" ]
			then
				todelete="$todelete $dirshort"
			fi
		fi
	done;

	# List the languages too little translated, and the alternative languages of such a language
	for alt in $alternatives
	do
		altlang=${alt%%:*}
		parentlang=${alt#*:}
		if [[ " $todelete " == *" $parentlang "* ]] && [[ " $todelete " != *" $altlang "* ]]
		then
			todelete="$todelete $altlang"
		fi
	done
	if [ -n "$todelete" ]
	then
		echo "***** Languages with a translation rate lower than $MINRATE% (deletion disabled):$todelete"
	fi
	#for dirshort in $todelete
	#do
	#	echo "***** Delete language directory htdocs/langs/$dirshort (translation rate lower than $MINRATE%)"
	#	rm -fr "htdocs/langs/$dirshort"
	#	exit_code=1
	#done
fi

exit $exit_code
