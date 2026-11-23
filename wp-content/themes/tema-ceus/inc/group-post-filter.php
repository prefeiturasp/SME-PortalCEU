<?php

// Os relacionamentos ACF sao armazenados como IDs, normalmente em arrays.
function wp37_normalize_relationship_ids($value) {
	$ids = [];
	foreach ((array) $value as $id) {
		if (is_scalar($id) && ctype_digit((string) $id) && (int) $id > 0) {
			$ids[] = (int) $id;
		}
	}
	return array_values(array_unique($ids));
}

// Filtra unidades/destaques e eventos pelos grupos do usuario.
function wp37_limit_posts_to_author($query) {
	if (!$query->is_main_query()) {
		return $query;
	}
	$parametros = [];
	foreach (['grupo_id', 'post_type', 'filter', 'list'] as $parametro) {
		$parametros[$parametro] = is_string($_GET[$parametro] ?? null) ? $_GET[$parametro] : '';
	}

	if ($parametros['grupo_id'] !== '' && $parametros['post_type'] === 'unidade') {
		$pages = wp37_normalize_relationship_ids(get_post_meta(absint($parametros['grupo_id']), 'unidades', true));
		$query->set('post__in', $pages ?: [0]);
	}

	$user = wp_get_current_user();
	if ($parametros['filter'] !== 'grupo' || !in_array($user->roles[0] ?? '', ['contributor', 'editor'], true)) {
		return $query;
	}

	$grupos = wp37_normalize_relationship_ids(get_user_meta($user->ID, 'grupo', true));
	$pages = [];
	$is_evento = $parametros['list'] === 'evento';
	if ($grupos) {
		// Carrega todos os grupos de uma vez, evitando uma consulta por grupo.
		update_meta_cache('post', $grupos);
		foreach ($grupos as $grupo) {
			$campos = $is_evento ? ['unidades'] : ['unidades', 'destaques_grupo'];
			foreach ($campos as $campo) {
				foreach (wp37_normalize_relationship_ids(get_post_meta($grupo, $campo, true)) as $id) {
					$pages[$id] = $id;
				}
			}
		}
	}
	$pages = array_values($pages);
	if (!$pages) {
		// No WordPress, um post__in vazio removeria a restricao.
		$query->set('post__in', [0]);
	} elseif ($is_evento) {
		$query->set('ceu_group_unit_ids', $pages);
	} else {
		$query->set('post__in', $pages);
	}
	return $query;
}
add_filter('pre_get_posts', 'wp37_limit_posts_to_author');

// EXISTS preserva paginacao/contagem sem carregar todos os IDs em PHP.
function wp37_group_events_where($where, $query) {
	$unidades = wp37_normalize_relationship_ids($query->get('ceu_group_unit_ids'));
	if (!$query->is_main_query() || !$unidades) {
		return $where;
	}
	global $wpdb;
	$placeholders = implode(', ', array_fill(0, count($unidades), '%s'));
	$args = array_merge([$wpdb->esc_like('ceus_participantes_') . '%'], $unidades);
	// Compara meta_value como texto para nao converter outros campos do
	// repetidor (datas/contadores) para numeros. Os IDs sao parametrizados.
	$where .= $wpdb->prepare(
		" AND EXISTS (
			SELECT 1 FROM {$wpdb->postmeta} AS ceu_group_meta
			WHERE ceu_group_meta.post_id = {$wpdb->posts}.ID
			AND (ceu_group_meta.meta_key = 'localizacao' OR ceu_group_meta.meta_key LIKE %s)
			AND ceu_group_meta.meta_value IN ($placeholders)
		)",
		$args
	);
	return $where;
}
add_filter('posts_where', 'wp37_group_events_where', 10, 2);
