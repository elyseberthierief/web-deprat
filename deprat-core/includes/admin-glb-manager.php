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
                <h2>Ouvrir des modèles 3D</h2>
                <label class="dglb-drop" id="dglb-drop" for="dglb-file">
                    <span class="dashicons dashicons-upload" aria-hidden="true"></span>
                    <strong>Choisir ou déposer un ou plusieurs fichiers GLB</strong>
                    <small>GLB 2.0 — 50 Mo maximum par fichier — lecture locale, sans import sur le site</small>
                    <input type="file" id="dglb-file" accept=".glb,model/gltf-binary" multiple>
                </label>
                <div id="dglb-viewport">
                    <div class="dglb-toolbar">
                        <button type="button" class="button" id="dglb-reset" disabled>Réinitialiser la vue</button>
                        <label><input id="dglb-rotate" type="checkbox" disabled> Rotation automatique</label>
                        <label>Fond <select id="dglb-background">
                            <option value="#a9b5c3">Gris studio</option><option value="#e2e7ec">Gris clair</option><option value="#ffffff">Blanc</option>
                            <option value="#263343">Anthracite</option>
                        </select></label>
                        <label>Exposition <input id="dglb-exposure" type="range" min="0.25" max="1.5" step="0.05" value="0.65" aria-label="Exposition du modèle"><output id="dglb-exposure-value">0,65</output></label>
                        <button type="button" class="button" id="dglb-compare" aria-pressed="false">Comparer (0)</button>
                        <button type="button" class="button" id="dglb-fullscreen">Plein écran</button>
                    </div>
                    <div class="dglb-stage" id="dglb-stage">
                        <div id="dglb-placeholder">Sélectionnez un fichier pour afficher le modèle 3D.</div>
                        <model-viewer id="dglb-viewer" hidden alt="Aperçu du modèle GLB" camera-controls
                            environment-image="neutral" tone-mapping="aces" exposure="0.65" shadow-intensity="0.65" shadow-softness="0.7" camera-orbit="35deg 70deg 120%" interaction-prompt="none" touch-action="pan-y"></model-viewer>
                        <div id="dglb-comparison" hidden></div>
                    </div>
                    <p class="dglb-status" id="dglb-status" role="status" aria-live="polite">Aucun modèle ouvert.</p>
                </div>
                <p class="description">Glissez pour tourner la pièce, utilisez la molette pour zoomer et le clic droit pour déplacer la vue.</p>
            </section>
            <section class="dglb-panel dglb-sidebar">
                <h2>Bibliothèque GLB</h2>
                <p>Fichiers locaux et médias DEPRAT. Cochez jusqu’à 4 pièces pour les comparer.</p>
                <div class="dglb-search">
                    <input type="search" id="dglb-search" aria-label="Rechercher un modèle" placeholder="Nom ou référence…">
                </div>
                <p id="dglb-count" aria-live="polite"><?php echo esc_html( number_format_i18n( $models->post_count ) ); ?> modèle(s)</p>
                <div class="dglb-list" id="dglb-list">
                    <?php foreach ( $models->posts as $model ) :
                        $url = wp_get_attachment_url( $model->ID );
                        if ( ! $url ) { continue; }
                        $filename = wp_basename( get_attached_file( $model->ID ) ?: $url );
                        ?>
                        <div class="dglb-item">
                            <button type="button" class="dglb-thumb" aria-label="Visualiser le modèle"><span>3D</span></button>
                            <div class="dglb-meta"><strong><?php echo esc_html( $model->post_title ?: $filename ); ?></strong>
                            <small><?php echo esc_html( $filename ); ?></small>
                            <div class="dglb-actions">
                                <button type="button" class="button dglb-open" data-url="<?php echo esc_url( $url ); ?>" data-name="<?php echo esc_attr( $filename ); ?>">Visualiser</button>
                                <a class="button" href="<?php echo esc_url( $url ); ?>" download>Télécharger</a>
                                <label><input type="checkbox" class="dglb-select"> Comparer</label>
                            </div></div>
                        </div>
                    <?php endforeach; ?>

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
    .deprat-glb-manager .dglb-layout{display:grid;grid-template-columns:minmax(0,1fr) minmax(280px,350px);gap:20px;margin-top:20px;align-items:start}
    .deprat-glb-manager .dglb-panel{background:#fff;border:1px solid #dce4ec;border-radius:12px;padding:20px;min-width:0}
    .deprat-glb-manager h2{margin-top:0;color:#173b60}
    .dglb-drop{display:flex;flex-direction:column;align-items:center;gap:8px;padding:22px;border:2px dashed #7ca7b1;background:#f4fafb;border-radius:9px;cursor:pointer;text-align:center}
    .dglb-drop.is-over{background:#d9f0ef;border-color:#20746e}
    .dglb-drop .dashicons{font-size:30px;width:30px;height:30px;color:#20746e}
    .dglb-drop input{max-width:100%}
    #dglb-viewport{margin-top:16px;background:#fff}
    .dglb-toolbar{display:flex;flex-wrap:wrap;align-items:center;gap:10px;padding:8px 0}
    .dglb-toolbar label{display:flex;align-items:center;gap:5px}
    .dglb-stage{height:clamp(420px,65vh,800px);position:relative;background:#a9b5c3;border-radius:9px;overflow:hidden}
    .dglb-stage model-viewer{display:block;width:100%;height:100%;background:transparent}
    .dglb-stage model-viewer[hidden]{display:none}
    #dglb-placeholder{position:absolute;inset:0;display:grid;place-items:center;padding:20px;text-align:center;color:#25374b}
    #dglb-placeholder[hidden]{display:none}
    .dglb-status{overflow-wrap:anywhere;padding:0 10px}
    .dglb-search{display:flex;gap:6px;flex-wrap:wrap}
    .dglb-search input{flex:1;min-width:100px}
    .dglb-item{border:1px solid #dce4ec;border-radius:10px;padding:8px;display:grid;grid-template-columns:78px minmax(0,1fr);align-items:center;gap:10px;overflow-wrap:anywhere;margin:8px 0;background:#f8fafc}
    .dglb-item.is-active{border-color:#21776f;background:#e8f4f2}
    .dglb-thumb{width:78px;height:78px;border:0;border-radius:7px;overflow:hidden;background:#a9b5c3;display:grid;place-items:center;cursor:pointer;color:#34465a;padding:0}
    .dglb-thumb img{width:100%;height:100%;object-fit:contain;display:block}
    .dglb-meta{min-width:0;display:grid;gap:5px}
    .dglb-meta strong,.dglb-meta small{overflow-wrap:anywhere}
    .dglb-sidebar{position:sticky;top:45px;max-height:calc(100vh - 65px);overflow:auto}
    .dglb-actions{display:flex;flex-wrap:wrap;gap:5px;align-items:center}
    .dglb-actions .button{font-size:11px}
    #dglb-comparison{height:100%;display:grid;grid-template-columns:repeat(2,minmax(0,1fr));grid-auto-rows:minmax(0,1fr);gap:4px;padding:4px;box-sizing:border-box}
    #dglb-comparison[hidden]{display:none}
    .dglb-compare-cell{display:flex;flex-direction:column;min-height:0;min-width:0;border:1px solid #718095;border-radius:6px;overflow:hidden}
    .dglb-compare-cell strong{padding:5px 8px;background:#fff;overflow-wrap:anywhere}
    .dglb-compare-cell model-viewer{flex:1;min-height:0;height:100%}
    .dglb-thumb-renderer{position:fixed;top:0;left:0;width:160px;height:160px;opacity:0.01;pointer-events:none;z-index:-1}
    #dglb-exposure{width:95px}
    .dglb-item[hidden],#dglb-pagination[hidden]{display:none}
    .dglb-item small{color:#596574}

    #dglb-viewport:fullscreen{display:flex;flex-direction:column;padding:12px;box-sizing:border-box}
    #dglb-viewport:fullscreen .dglb-stage{flex:1;height:auto}
    @media(max-width:1100px){.deprat-glb-manager .dglb-layout{grid-template-columns:1fr}.dglb-sidebar{position:static;max-height:none}}
    </style>
    <script>
    (function(){
        'use strict';
        var viewer=document.getElementById('dglb-viewer'), input=document.getElementById('dglb-file'),
            drop=document.getElementById('dglb-drop'), stage=document.getElementById('dglb-stage'),
            placeholder=document.getElementById('dglb-placeholder'), status=document.getElementById('dglb-status'),
            reset=document.getElementById('dglb-reset'), rotate=document.getElementById('dglb-rotate'),
            fullscreen=document.getElementById('dglb-fullscreen'), viewport=document.getElementById('dglb-viewport'),
            comparison=document.getElementById('dglb-comparison'), compare=document.getElementById('dglb-compare'),
            exposure=document.getElementById('dglb-exposure'), search=document.getElementById('dglb-search'),
            list=document.getElementById('dglb-list'), count=document.getElementById('dglb-count'),
            pagination=document.getElementById('dglb-pagination'), previous=document.getElementById('dglb-prev'),
            next=document.getElementById('dglb-next'), pageLabel=document.getElementById('dglb-page');
        var items=[], selected=new Set(), active=null, comparing=false, page=0, pageSize=12;
        var thumbQueue=[], thumbBusy=false, thumbRenderer=null, closed=false, importChain=Promise.resolve();
        function report(message){status.textContent=message;}
        function renderSettings(el){
            el.setAttribute('environment-image','neutral');
            el.setAttribute('tone-mapping','aces');
            el.setAttribute('exposure',exposure.value);
            el.setAttribute('shadow-intensity','0.65');
            el.setAttribute('shadow-softness','0.7');
            el.setAttribute('camera-orbit','35deg 70deg 120%');
            el.setAttribute('interaction-prompt','none');
        }
        function currentViewers(){return comparing?Array.from(comparison.querySelectorAll('model-viewer')):[viewer];}
        function controls(enabled){reset.disabled=!enabled;rotate.disabled=!enabled;}
        function markActive(){items.forEach(function(item){item.row.classList.toggle('is-active',item===active&&!comparing);item.open.setAttribute('aria-pressed',String(item===active&&!comparing));});}
        function updateCompare(){
            compare.textContent=(comparing?'Quitter la comparaison':'Comparer')+' ('+selected.size+')';
            compare.disabled=!comparing&&selected.size<2;
            compare.setAttribute('aria-pressed',String(comparing));
            items.forEach(function(item){item.check.checked=selected.has(item);item.check.disabled=selected.size>=4&&!selected.has(item);});
        }
        function showSingle(item){
            comparing=false;comparison.hidden=true;comparison.replaceChildren();active=item||null;
            viewer.hidden=!item;placeholder.hidden=!!item;viewer.removeAttribute('src');viewer.setAttribute('exposure',exposure.value);viewer.toggleAttribute('auto-rotate',rotate.checked);controls(false);
            if(item){report('Chargement : '+item.name+'…');viewer.setAttribute('src',item.url);}
            else{report('Aucun modèle ouvert.');}
            updateCompare();markActive();
        }
        function showComparison(){
            if(selected.size<2){showSingle(active||Array.from(selected)[0]);return;}
            comparing=true;viewer.hidden=true;viewer.removeAttribute('src');placeholder.hidden=true;comparison.hidden=false;
            comparison.replaceChildren();
            selected.forEach(function(item){
                var cell=document.createElement('div'), label=document.createElement('strong'), model=document.createElement('model-viewer');
                cell.className='dglb-compare-cell';label.textContent=item.name;
                model.setAttribute('alt',item.name);model.setAttribute('camera-controls','');model.setAttribute('touch-action','pan-y');
                renderSettings(model);model.toggleAttribute('auto-rotate',rotate.checked);
                model.addEventListener('error',function(){label.textContent=item.name+' — erreur de lecture';});
                cell.append(label,model);comparison.append(cell);model.setAttribute('src',item.url);
            });
            controls(true);report('Comparaison de '+selected.size+' modèles — vues indépendantes.');updateCompare();markActive();
        }
        function filterModels(){
            var term=search.value.trim().toLocaleLowerCase();
            var matches=items.filter(function(item){return (item.name+' '+item.title).toLocaleLowerCase().includes(term);});
            var pages=Math.max(1,Math.ceil(matches.length/pageSize));page=Math.max(0,Math.min(page,pages-1));
            items.forEach(function(item){item.row.hidden=true;});
            matches.slice(page*pageSize,(page+1)*pageSize).forEach(function(item){item.row.hidden=false;queueThumb(item);});
            count.textContent=matches.length+' modèle(s)';pagination.hidden=pages<=1;previous.disabled=page===0;next.disabled=page>=pages-1;
            pageLabel.textContent=(page+1)+' / '+pages;
        }
        function bindItem(item){
            item.open.addEventListener('click',function(){showSingle(item);});
            item.thumb.addEventListener('click',function(){showSingle(item);});
            item.check.addEventListener('change',function(){
                if(item.check.checked&&selected.size<4){selected.add(item);}else{selected.delete(item);}
                updateCompare();if(comparing){showComparison();}
            });
        }
        function queueThumb(item){
            if(item.thumbState){return;}item.thumbState='queued';thumbQueue.push(item);void pumpThumbs();
        }
        async function pumpThumbs(){
            if(thumbBusy||closed||!customElements.get('model-viewer')){return;}
            thumbBusy=true;
            try{
                while(thumbQueue.length&&!closed){
                    var item=thumbQueue.shift();
                    if(item.row.hidden){item.thumbState='';continue;}
                    if(!thumbRenderer){
                        thumbRenderer=document.createElement('model-viewer');thumbRenderer.className='dglb-thumb-renderer';
                        thumbRenderer.setAttribute('aria-hidden','true');thumbRenderer.setAttribute('loading','eager');thumbRenderer.setAttribute('reveal','auto');
                        renderSettings(thumbRenderer);document.body.append(thumbRenderer);
                    }
                    var renderer=thumbRenderer;
                    try{
                        await new Promise(function(resolve,reject){
                            var timer, finish=function(error){
                                clearTimeout(timer);renderer.removeEventListener('load',loaded);renderer.removeEventListener('error',failed);
                                if(error){reject(error);}else{resolve();}
                            }, loaded=function(){finish();},failed=function(){finish(new Error('GLB'));};
                            renderer.removeAttribute('src');renderer.addEventListener('load',loaded);renderer.addEventListener('error',failed);
                            timer=setTimeout(function(){finish(new Error('Timeout'));},15000);
                            renderer.setAttribute('src',item.url);
                        });
                        await new Promise(function(resolve){requestAnimationFrame(function(){requestAnimationFrame(resolve);});});
                        var blob=await renderer.toBlob({mimeType:'image/png',idealAspect:true});
                        if(!blob||closed||!item.row.isConnected){continue;}
                        item.previewUrl=URL.createObjectURL(blob);
                        var img=document.createElement('img');img.alt='';img.src=item.previewUrl;
                        item.thumb.replaceChildren(img);item.thumbState='done';
                    }catch(error){item.thumbState='failed';item.thumb.title='Miniature indisponible';renderer.remove();thumbRenderer=null;}
                }
            }finally{if(thumbRenderer){thumbRenderer.remove();thumbRenderer=null;}thumbBusy=false;}
        }
        function appendLocal(file){
            var row=document.createElement('div'), thumb=document.createElement('button'), icon=document.createElement('span'),
                meta=document.createElement('div'), title=document.createElement('strong'), detail=document.createElement('small'),
                actions=document.createElement('div'), open=document.createElement('button'), checkLabel=document.createElement('label'),
                check=document.createElement('input'), remove=document.createElement('button');
            row.className='dglb-item';thumb.className='dglb-thumb';thumb.type='button';thumb.setAttribute('aria-label','Visualiser '+file.name);
            icon.textContent='3D';thumb.append(icon);meta.className='dglb-meta';title.textContent=file.name;
            detail.textContent='Local · '+(file.size/1048576).toFixed(2)+' Mo';actions.className='dglb-actions';
            open.type='button';open.className='button dglb-open';open.textContent='Visualiser';
            check.type='checkbox';check.className='dglb-select';checkLabel.append(check,document.createTextNode(' Comparer'));
            remove.type='button';remove.className='button';remove.textContent='Retirer';
            actions.append(open,checkLabel,remove);meta.append(title,detail,actions);row.append(thumb,meta);
            var item={row:row,thumb:thumb,open:open,check:check,name:file.name,title:file.name,url:URL.createObjectURL(file),local:true};
            bindItem(item);
            remove.addEventListener('click',function(){
                selected.delete(item);items=items.filter(function(entry){return entry!==item;});row.remove();
                if(comparing){if(active===item){active=null;}showComparison();}else if(active===item){showSingle(items[0]||null);}
                URL.revokeObjectURL(item.url);if(item.previewUrl){URL.revokeObjectURL(item.previewUrl);}
                updateCompare();filterModels();
            });
            return item;
        }
        async function openLocalFiles(files){
            var added=[],invalid=[];
            for(var file of files){
                try{
                    if(!/\.glb$/i.test(file.name)||file.size<20||file.size>50*1024*1024){throw new Error('format');}
                    var header=new DataView(await file.slice(0,20).arrayBuffer());
                    if(header.getUint32(0,true)!==0x46546c67||header.getUint32(4,true)!==2||
                        header.getUint32(8,true)!==file.size||header.getUint32(12,true)<2||
                        header.getUint32(12,true)>file.size-20||header.getUint32(16,true)!==0x4e4f534a){throw new Error('header');}
                    if(closed){return;}
                    added.push(appendLocal(file));
                }catch(e){invalid.push(file.name);}
            }
            added.slice().reverse().forEach(function(item){list.prepend(item.row);});
            items=added.concat(items);
            if(added.length){search.value='';page=0;showSingle(added[0]);filterModels();}
            if(invalid.length){report('Fichiers ignorés (GLB 2.0 invalide ou > 50 Mo) : '+invalid.join(', '));}
        }
        function enqueueFiles(files){var batch=Array.from(files);importChain=importChain.then(function(){return openLocalFiles(batch);}).catch(function(){report('Impossible de lire les fichiers.');});}
        Array.from(list.querySelectorAll('.dglb-item')).forEach(function(row){
            var open=row.querySelector('.dglb-open'),item={row:row,open:open,thumb:row.querySelector('.dglb-thumb'),
                check:row.querySelector('.dglb-select'),name:open.dataset.name,title:row.querySelector('strong').textContent,url:open.dataset.url};
            bindItem(item);items.push(item);
        });
        input.addEventListener('change',function(){enqueueFiles(input.files);input.value='';});
        ['dragenter','dragover'].forEach(function(event){drop.addEventListener(event,function(e){e.preventDefault();drop.classList.add('is-over');});});
        ['dragleave','drop'].forEach(function(event){drop.addEventListener(event,function(e){e.preventDefault();drop.classList.remove('is-over');});});
        drop.addEventListener('drop',function(e){enqueueFiles(e.dataTransfer.files);});
        search.addEventListener('input',function(){page=0;filterModels();});
        previous.addEventListener('click',function(){page--;filterModels();});
        next.addEventListener('click',function(){page++;filterModels();});
        compare.addEventListener('click',function(){if(comparing){showSingle(active||Array.from(selected)[0]);}else{showComparison();}});
        viewer.addEventListener('load',function(){if(active&&!comparing){controls(true);report(active.name+' — modèle chargé.');}});
        viewer.addEventListener('error',function(){if(active&&!comparing){controls(false);report('Impossible d’afficher '+active.name+'.');}});
        reset.addEventListener('click',function(){
            currentViewers().forEach(function(model){model.cameraOrbit='35deg 70deg 120%';model.cameraTarget='auto auto auto';model.fieldOfView='auto';
                if(typeof model.jumpCameraToGoal==='function'){model.jumpCameraToGoal();}});
        });
        rotate.addEventListener('change',function(){currentViewers().forEach(function(model){model.toggleAttribute('auto-rotate',rotate.checked);});});
        exposure.addEventListener('input',function(){document.getElementById('dglb-exposure-value').textContent=Number(exposure.value).toFixed(2).replace('.',',');
            currentViewers().forEach(function(model){model.setAttribute('exposure',exposure.value);});});
        document.getElementById('dglb-background').addEventListener('change',function(e){stage.style.backgroundColor=e.target.value;});
        fullscreen.disabled=!document.fullscreenEnabled||typeof viewport.requestFullscreen!=='function';
        fullscreen.addEventListener('click',async function(){
            try{if(document.fullscreenElement){await document.exitFullscreen();}else{await viewport.requestFullscreen();}}
            catch(e){report('Le plein écran n’est pas disponible.');}
        });
        document.addEventListener('fullscreenchange',function(){fullscreen.textContent=document.fullscreenElement===viewport?'Quitter le plein écran':'Plein écran';});
        window.addEventListener('pagehide',function(e){if(!e.persisted){closed=true;items.forEach(function(item){if(item.local){URL.revokeObjectURL(item.url);}if(item.previewUrl){URL.revokeObjectURL(item.previewUrl);}});}});
        window.addEventListener('load',function(){if(!customElements.get('model-viewer')){report('La visionneuse 3D n’a pas pu se charger. Vérifiez la connexion.');}});
        customElements.whenDefined('model-viewer').then(function(){void pumpThumbs();});
        updateCompare();filterModels();
    }());
    </script>
    <?php
}
