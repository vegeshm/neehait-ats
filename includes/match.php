<?php
/**
 * Match score (v1.8.0): how well a Candidate Database profile fits a requirement, 0-100.
 * Rule based and explainable (no paid AI): it uses the fields the team already fills in.
 *   Mandatory skills 60 · Preferred skills 15 · Experience 15 · Location 10
 * A part with nothing to compare (e.g. no preferred skills on the requirement) is left out
 * and the score is scaled to 100 over the remaining parts.
 */
defined('APP_ROOT') or exit;

const MATCH_RANK_LIMIT = 3000; // "Best match" sorting scores at most this many search results

/** "Java, Spring Boot (must); AWS | Docker" -> ['java', 'spring boot', 'aws', 'docker'] */
function match_split_skills(?string $text): array
{
    $text = preg_replace('/\([^)]*\)/u', ' ', rich_to_text($text)); // v1.9.11: formatted skills -> "• Java\n• AWS"
    $out = [];
    foreach (preg_split('/[,;\n\r|•\/]+|\s+(?:and|or)\s+/iu', $text) as $s) {
        $s = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $s), " \t.-:*"));
        if ($s !== '' && mb_strlen($s) <= 60 && !in_array($s, $out, true)) {
            $out[] = $s;
        }
    }
    return array_slice($out, 0, 30);
}

/** "5-8 years" -> [5, 8]; "5+ yrs" / "min 5" -> [5, null]; "" -> [null, null] */
function match_experience_range(?string $text): array
{
    preg_match_all('/\d+(?:\.\d+)?/', (string) $text, $m);
    $n = array_map('floatval', $m[0]);
    if (!$n) {
        return [null, null];
    }
    if (count($n) >= 2 && $n[1] >= $n[0]) {
        return [$n[0], $n[1]];
    }
    return [$n[0], null];
}

/** What a requirement asks for, ready for scoring. */
function match_requirement_terms(array $req): array
{
    [$min, $max] = match_experience_range($req['experience'] ?? '');
    $locs = [];
    foreach (preg_split('/\s*(?:[\/,|;]|\band\b|\bor\b)\s*/i', (string) ($req['location'] ?? '')) as $l) {
        $l = mb_strtolower(trim(preg_replace('/\([^)]*\)/', '', $l)));
        if ($l !== '') {
            $locs[] = $l;
        }
    }
    return [
        'mandatory' => match_split_skills($req['skills'] ?? ''),
        'preferred' => match_split_skills($req['preferred_skills'] ?? ''),
        'exp_min'   => $min,
        'exp_max'   => $max,
        'locations' => $locs,
        'remote'    => stripos((string) ($req['work_mode'] ?? ''), 'remote') !== false,
    ];
}

/** Does the text contain the skill as a whole word? (works for "c++", ".net", "node.js") */
function match_has(string $hay, string $skill): bool
{
    return (bool) preg_match('/(?<![\p{L}\p{N}])' . preg_quote($skill, '/') . '(?![\p{L}\p{N}])/u', $hay);
}

/**
 * Scores one profile. $p needs skills, designation, profile_title, certification, job_role,
 * experience_years, current_location, preferred_locations.
 * Returns ['score' => 0-100, 'matched' => [...], 'missing' => [...], 'parts' => [...]].
 */
function match_score(array $p, array $t): array
{
    $hay = mb_strtolower(implode(' | ', [$p['skills'] ?? '', $p['designation'] ?? '', $p['profile_title'] ?? '', $p['certification'] ?? '', $p['job_role'] ?? '']));
    $got = $weight = 0.0;
    $parts = [];
    $matched = $missing = [];
    if ($t['mandatory']) {
        foreach ($t['mandatory'] as $s) {
            if (match_has($hay, $s)) {
                $matched[] = $s;
            } else {
                $missing[] = $s;
            }
        }
        $v = 60 * count($matched) / count($t['mandatory']);
        $got += $v;
        $weight += 60;
        $parts['mandatory'] = count($matched) . '/' . count($t['mandatory']);
    }
    if ($t['preferred']) {
        $hit = array_values(array_filter($t['preferred'], fn($s) => match_has($hay, $s)));
        $got += 15 * count($hit) / count($t['preferred']);
        $weight += 15;
        $matched = array_merge($matched, $hit);
        $parts['preferred'] = count($hit) . '/' . count($t['preferred']);
    }
    if ($t['exp_min'] !== null) {
        $weight += 15;
        $e = $p['experience_years'] ?? null;
        if ($e === null || $e === '') {
            $got += 5; // unknown: a little credit, so profiles without a number are not buried
            $parts['experience'] = 'unknown';
        } else {
            $e = (float) $e;
            $max = $t['exp_max'] ?? INF;
            $gap = $e < $t['exp_min'] ? $t['exp_min'] - $e : ($e > $max ? $e - $max : 0);
            $got += $gap <= 0 ? 15 : ($gap <= 1 ? 9 : ($gap <= 2 ? 4 : 0));
            $parts['experience'] = $gap <= 0 ? 'fits' : 'off by ' . rtrim(rtrim(number_format($gap, 1), '0'), '.') . ' yr';
        }
    }
    if ($t['locations'] && !$t['remote']) {
        $weight += 10;
        $where = mb_strtolower(($p['current_location'] ?? '') . ' | ' . ($p['preferred_locations'] ?? ''));
        $ok = preg_match('/\b(anywhere|any location|pan india|all india)\b/u', $where);
        foreach ($t['locations'] as $l) {
            $ok = $ok || ($l !== '' && str_contains($where, $l));
        }
        $got += $ok ? 10 : 0;
        $parts['location'] = $ok ? 'fits' : 'other';
    }
    $score = $weight > 0 ? (int) round($got * 100 / $weight) : null;
    return ['score' => $score, 'matched' => array_values(array_unique($matched)), 'missing' => $missing, 'parts' => $parts];
}

/** Requirement the current user may see, as match terms (null if none / no access). */
function match_terms_for(int $reqId): ?array
{
    if ($reqId <= 0) {
        return null;
    }
    $req = entity_find('requirements', $reqId, true);
    return $req ? match_requirement_terms($req) : null;
}
