<?php
/**
 * Visionneuse GLB interne : lecture locale sans envoi et accès aux modèles
 * déjà présents dans la médiathèque DEPRAT.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

add_action( 'admin_menu', static function () {
    add_menu_page( 'Gestion GLB', 'Gestion GLB', 'manage_options',
        'deprat-glb-manager', 'deprat_admin_glb_manager_page', 'dashicons-art', 69 );
} );

add_action( 'admin_enqueue_scripts', static function ( $hook ) {
    if ( 'toplevel_page_deprat-glb-manager' !== $hook || ! current_user_can( 'manage_options' ) ) { return; }
    // Même visionneuse et même filtre type=module que les fiches produit.
    wp_enqueue_script( 'deprat-model-viewer', 'https://ajax.googleapis.com/ajax/libs/model-viewer/4.4.0/model-viewer.min.js', array(), '4.4.0', true );
} );

function deprat_admin_glb_manager_page() {
    if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Accès réservé à l’administration.' ); }
    $models = new WP_Query( array(
        'post_type' => 'attachment',
        'post_status' => 'inherit',
        'post_mime_type' => 'model/gltf-binary',
        'posts_per_page' => -1,
        'no_found_rows' => true,
        'orderby' => 'date',
        'order' => 'DESC',
    ) );
    ?>
    <div class="wrap deprat-glb-manager">
        <h1>Gestion GLB</h1>
        <p>Visionnez vos pièces et assemblages 3D sans quitter l’administration DEPRAT.</p>
        <div class="dglb-layout">
            <section class="dglb-panel">
                <h2>Ouvrir un modèle 3D</h2>
                <label class="dglb-drop" id="dglb-drop" for="dglb-file">
                    <span class="dashicons dashicons-upload" aria-hidden="true"></span>
                    <strong>Choisir ou déposer un fichier GLB</strong>
                    <small>GLB 2.0 — 50 Mo maximum — lecture locale, sans import sur le site</small>
                    <input type="file" id="dglb-file" accept=".glb,model/gltf-binary">
                </label>
                <div id="dglb-viewport">
                    <div class="dglb-toolbar">
                        <button type="button" class="button" id="dglb-reset" disabled>Réinitialiser la vue</button>
                        <label><input id="dglb-rotate" type="checkbox" disabled> Rotation automatique</label>
                        <label>Fond <select id="dglb-background">
                            <option value="#f0f3f7">Gris clair</option><option value="#ffffff">Blanc</option>
                            <option value="#263343">Anthracite</option>
                        </select></label>
                        <button type="button" class="button" id="dglb-fullscreen">Plein écran</button>
                    </div>
                    <div class="dglb-stage" id="dglb-stage">
                        <div id="dglb-placeholder">Sélectionnez un fichier pour afficher le modèle 3D.</div>
                        <model-viewer id="dglb-viewer" hidden alt="Aperçu du modèle GLB" camera-controls
                            shadow-intensity="0.7" interaction-prompt="none" touch-action="pan-y"></model-viewer>
                    </div>
                    <p class="dglb-status" id="dglb-status" role="status" aria-live="polite">Aucun modèle ouvert.</p>
                </div>
                <p class="description">Glissez pour tourner la pièce, utilisez la molette pour zoomer et le clic droit pour déplacer la vue.</p>
            </section>
            <section class="dglb-panel">
                <h2>Bibliothèque GLB</h2>
                <p>Modèles déjà importés dans les médias DEPRAT.</p>
                <div class="dglb-search">
                    <input type="search" id="dglb-search" aria-label="Rechercher un modèle" placeholder="Nom ou référence…">
                </div>
                <p id="dglb-count" aria-live="polite"><?php echo esc_html( number_format_i18n( $models->post_count ) ); ?> modèle(s)</p>
                <div class="dglb-list">
                    <?php foreach ( $models->posts as $model ) :
                        $url = wp_get_attachment_url( $model->ID );
                        if ( ! $url ) { continue; }
                        $filename = wp_basename( get_attached_file( $model->ID ) ?: $url );
                        ?>
                        <div class="dglb-item">
                            <strong><?php echo esc_html( $model->post_title ?: $filename ); ?></strong>
                            <small><?php echo esc_html( $filename ); ?></small>
                            <div>
                                <button type="button" class="button dglb-open" data-url="<?php echo esc_url( $url ); ?>" data-name="<?php echo esc_attr( $filename ); ?>">Visualiser</button>
                                <a class="button" href="<?php echo esc_url( $url ); ?>" download>Télécharger</a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    <?php if ( ! $models->have_posts() ) : ?>
                        <p>Aucun fichier GLB trouvé.</p>
                    <?php endif; ?>
                </div>
                <div class="dglb-toolbar" id="dglb-pagination" hidden>
                    <button class="button" type="button" id="dglb-prev">Précédent</button>
                    <span id="dglb-page"></span>
                    <button class="button" type="button" id="dglb-next">Suivant</button>
                </div>
            </section>
        </div>
    </div>
    <style>
    .deprat-glb-manager .dglb-layout{display:grid;grid-template-columns:minmax(0,2fr) minmax(250px,1fr);gap:20px;margin-top:20px;align-items:start}
    .deprat-glb-manager .dglb-panel{background:#fff;border:1px solid #dce4ec;border-radius:12px;padding:20px;min-width:0}
    .deprat-glb-manager h2{margin-top:0;color:#173b60}
    .dglb-drop{display:flex;flex-direction:column;align-items:center;gap:8px;padding:22px;border:2px dashed #7ca7b1;background:#f4fafb;border-radius:9px;cursor:pointer;text-align:center}
    .dglb-drop.is-over{background:#d9f0ef;border-color:#20746e}
    .dglb-drop .dashicons{font-size:30px;width:30px;height:30px;color:#20746e}
    .dglb-drop input{max-width:100%}
    #dglb-viewport{margin-top:16px;background:#fff}
    .dglb-toolbar{display:flex;flex-wrap:wrap;align-items:center;gap:10px;padding:8px 0}
    .dglb-toolbar label{display:flex;align-items:center;gap:5px}
    .dglb-stage{height:clamp(320px,55vh,650px);position:relative;background:#f0f3f7;border-radius:9px;overflow:hidden}
    .dglb-stage model-viewer{display:block;width:100%;height:100%;background:transparent}
    .dglb-stage model-viewer[hidden]{display:none}
    #dglb-placeholder{position:absolute;inset:0;display:grid;place-items:center;padding:20px;text-align:center;color:#536375}
    #dglb-placeholder[hidden]{display:none}
    .dglb-status{overflow-wrap:anywhere;padding:0 10px}
    .dglb-search{display:flex;gap:6px;flex-wrap:wrap}
    .dglb-search input{flex:1;min-width:100px}
    .dglb-item{border-top:1px solid #e1e6eb;padding:12px 0;display:grid;gap:6px;overflow-wrap:anywhere}
    .dglb-item[hidden],#dglb-pagination[hidden]{display:none}
    .dglb-item small{color:#596574}
    .dglb-item div{display:flex;gap:6px;flex-wrap:wrap}
    #dglb-viewport:fullscreen{display:flex;flex-direction:column;padding:12px;box-sizing:border-box}
    #dglb-viewport:fullscreen .dglb-stage{flex:1;height:auto}
    @media(max-width:1100px){.deprat-glb-manager .dglb-layout{grid-template-columns:1fr}}
    </style>
    <script>
    (function(){
        'use strict';
        var viewer=document.getElementById('dglb-viewer'), input=document.getElementById('dglb-file'),
            drop=document.getElementById('dglb-drop'), stage=document.getElementById('dglb-stage'),
            placeholder=document.getElementById('dglb-placeholder'), status=document.getElementById('dglb-status'),
            reset=document.getElementById('dglb-reset'), rotate=document.getElementById('dglb-rotate'),
            fullscreen=document.getElementById('dglb-fullscreen'), viewport=document.getElementById('dglb-viewport');
        var objectUrl='', name='', request=0;
        var search=document.getElementById('dglb-search'), items=Array.from(document.querySelectorAll('.dglb-item')),
            count=document.getElementById('dglb-count'), pagination=document.getElementById('dglb-pagination'),
            previous=document.getElementById('dglb-prev'), next=document.getElementById('dglb-next'),
            pageLabel=document.getElementById('dglb-page'), page=0, pageSize=30;
        function filterModels(){
            var term=search.value.trim().toLocaleLowerCase();
            var matches=items.filter(function(item){return item.textContent.toLocaleLowerCase().includes(term);});
            var pages=Math.max(1,Math.ceil(matches.length/pageSize));
            page=Math.max(0,Math.min(page,pages-1));
            items.forEach(function(item){item.hidden=true;});
            matches.slice(page*pageSize,(page+1)*pageSize).forEach(function(item){item.hidden=false;});
            count.textContent=matches.length+' modèle(s)';
            pagination.hidden=pages<=1;previous.disabled=page===0;next.disabled=page>=pages-1;
            pageLabel.textContent=(page+1)+' / '+pages;
        }
        search.addEventListener('input',function(){page=0;filterModels();});
        previous.addEventListener('click',function(){page--;filterModels();});
        next.addEventListener('click',function(){page++;filterModels();});
        filterModels();
        function revoke(){ if(objectUrl){URL.revokeObjectURL(objectUrl);objectUrl='';} }
        function report(message){status.textContent=message;}
        function setSource(url,label,local){
            viewer.removeAttribute('src');revoke();
            if(local){objectUrl=URL.createObjectURL(local);url=objectUrl;}
            name=label;viewer.hidden=false;placeholder.hidden=true;reset.disabled=true;rotate.disabled=true;
            report('Chargement : '+name+'…');
            viewer.setAttribute('src',url);
        }
        async function openLocal(file){
            var ticket=++request;
            if(!file){return;}
            if(!/\.glb$/i.test(file.name)||file.size<20||file.size>50*1024*1024){
                report('Choisissez un fichier GLB de 50 Mo maximum.');return;
            }
            try{
                var header=new DataView(await file.slice(0,20).arrayBuffer());
                if(ticket!==request){return;}
                if(header.getUint32(0,true)!==0x46546c67||header.getUint32(4,true)!==2||
                    header.getUint32(8,true)!==file.size||header.getUint32(12,true)<2||
                    header.getUint32(12,true)>file.size-20||header.getUint32(16,true)!==0x4e4f534a){
                    report('Le fichier ne semble pas être un GLB 2.0 valide.');return;
                }
                setSource('',file.name,file);
            }catch(e){if(ticket===request){report('Impossible de lire ce fichier.');}}
        }
        input.addEventListener('change',function(){openLocal(input.files[0]);input.value='';});
        ['dragenter','dragover'].forEach(function(event){drop.addEventListener(event,function(e){e.preventDefault();drop.classList.add('is-over');});});
        ['dragleave','drop'].forEach(function(event){drop.addEventListener(event,function(e){e.preventDefault();drop.classList.remove('is-over');});});
        drop.addEventListener('drop',function(e){if(e.dataTransfer.files.length){openLocal(e.dataTransfer.files[0]);}});
        document.querySelectorAll('.dglb-open').forEach(function(button){
            button.addEventListener('click',function(){++request;setSource(button.dataset.url,button.dataset.name,null);});
        });
        viewer.addEventListener('load',function(){reset.disabled=false;rotate.disabled=false;report(name+' — modèle chargé.');});
        viewer.addEventListener('error',function(){reset.disabled=true;rotate.disabled=true;report('Impossible d’afficher '+name+'. Vérifiez le fichier et sa compatibilité.');});
        reset.addEventListener('click',function(){
            viewer.cameraOrbit='0deg 75deg 105%';viewer.cameraTarget='auto auto auto';viewer.fieldOfView='auto';
            if(typeof viewer.jumpCameraToGoal==='function'){viewer.jumpCameraToGoal();}
        });
        rotate.addEventListener('change',function(){viewer.toggleAttribute('auto-rotate',rotate.checked);});
        document.getElementById('dglb-background').addEventListener('change',function(e){stage.style.backgroundColor=e.target.value;});
        fullscreen.disabled=!document.fullscreenEnabled||typeof viewport.requestFullscreen!=='function';
        fullscreen.addEventListener('click',async function(){
            try{if(document.fullscreenElement){await document.exitFullscreen();}else{await viewport.requestFullscreen();}}
            catch(e){report('Le plein écran n’est pas disponible.');}
        });
        document.addEventListener('fullscreenchange',function(){fullscreen.textContent=document.fullscreenElement===viewport?'Quitter le plein écran':'Plein écran';});
        window.addEventListener('pagehide',function(e){if(!e.persisted){revoke();}});
        window.addEventListener('load',function(){if(!customElements.get('model-viewer')){report('La visionneuse 3D n’a pas pu se charger. Vérifiez la connexion.');}});
    }());
    </script>
    <?php
}
