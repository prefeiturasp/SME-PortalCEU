<?php

// Cache somente na requisicao: nao persiste permissoes entre acessos.
function ceu_group_edit_permissions($user_id) {
    static $permissions = [];
    $user_id = (int) $user_id;
    if (isset($permissions[$user_id])) {
        return $permissions[$user_id];
    }

    $grupos = [];
    foreach ((array) get_user_meta($user_id, 'grupo', true) as $grupo) {
        if (is_scalar($grupo) && ctype_digit((string) $grupo) && (int) $grupo > 0) {
            $grupos[(int) $grupo] = (int) $grupo;
        }
    }
    $grupos = array_values($grupos);
    $pages = [];
    if ($grupos) {
        update_meta_cache('post', $grupos);
        foreach ($grupos as $grupo) {
            foreach (['unidades', 'destaques_grupo'] as $campo) {
                foreach ((array) get_post_meta($grupo, $campo, true) as $id) {
                    if (is_scalar($id) && ctype_digit((string) $id) && (int) $id > 0) {
                        $pages[(int) $id] = true;
                    }
                }
            }
        }
    }

    // Mantem a resolucao preexistente deste campo ACF, sem ampliar a regra.
    $all_pages = $grupos ? (bool) get_field('todas_as_paginas', $grupos) : false;
    $permissions[$user_id] = ['pages' => $pages, 'all_pages' => $all_pages];
    return $permissions[$user_id];
}

// Verifica apenas o post solicitado, em vez de consultar todos os eventos
// das unidades a cada current_user_can() executado na listagem.
function wpse_user_can_edit($user_id, $page_id) {
    global $pagenow;
    static $post_permissions = [];
    if ($pagenow === 'post-new.php') {
        return true;
    }
    $user = get_userdata($user_id);
    if (!$user) {
        return false;
    }
    if (in_array('administrator', $user->roles, true)) {
        return true;
    }

    $cache_key = (int) $user_id . ':' . (int) $page_id;
    if (array_key_exists($cache_key, $post_permissions)) {
        return $post_permissions[$cache_key];
    }

    $permissions = ceu_group_edit_permissions($user_id);
    if ($permissions['all_pages']) {
        return $post_permissions[$cache_key] = true;
    }
    if (isset($permissions['pages'][(int) $page_id])) {
        return $post_permissions[$cache_key] = true;
    }
    if (!$permissions['pages']) {
        return $post_permissions[$cache_key] = false;
    }
    $post = get_post($page_id);
    if (!$post || $post->post_type !== 'post') {
        return $post_permissions[$cache_key] = false;
    }

    // Metadados crus evitam formatar todo o repetidor ACF e carregar os
    // objetos dos posts relacionados. O WP reutiliza o cache de metadados.
    foreach ((array) get_post_meta($page_id) as $key => $values) {
        if ($key !== 'localizacao' && !preg_match('/^ceus_participantes_[0-9]+_localizacao_serie$/D', $key)) {
            continue;
        }
        foreach ($values as $value) {
            if (is_scalar($value) && ctype_digit((string) $value) && isset($permissions['pages'][(int) $value])) {
                return $post_permissions[$cache_key] = true;
            }
        }
    }
    return $post_permissions[$cache_key] = false;
}
