(function(){
    'use strict';

    var config = window.atvLicenseManagerAdmin || {};
    var nonce = config.nonce || '';
    var ajaxUrl = config.ajaxUrl || '';

    document.getElementById('atvlm-generate-btn').addEventListener('click', function(){
        var count = parseInt(document.getElementById('atvlm-gen-count').value) || 1;
        if(count < 1) count = 1;
        if(count > 500) count = 500;

        var btn = this;
        var status = document.getElementById('atvlm-gen-status');
        btn.disabled = true;
        btn.textContent = 'Generating...';
        status.style.display = 'block';
        status.style.background = '#fff3cd';
        status.style.color = '#856404';
        status.textContent = 'Generating ' + count + ' unique codes...';

        var data = new FormData();
        data.append('action', 'atv_license_manager_generate_codes');
        data.append('nonce', nonce);
        data.append('count', count);

        fetch(ajaxUrl, { method: 'POST', body: data })
            .then(function(r){ return r.json(); })
            .then(function(resp){
                btn.disabled = false;
                btn.textContent = 'Generate Codes';
                if(resp.success){
                    var codes = resp.data.codes;
                    document.getElementById('atvlm-generated-codes').value = codes.join('\n');
                    document.getElementById('atvlm-gen-total').textContent = codes.length;
                    document.getElementById('atvlm-generated-box').style.display = 'block';
                    status.style.background = '#d4edda';
                    status.style.color = '#155724';
                    status.textContent = codes.length + ' unique codes generated successfully.';
                } else {
                    status.style.background = '#f8d7da';
                    status.style.color = '#721c24';
                    status.textContent = resp.data.message || 'Error generating codes.';
                }
            })
            .catch(function(err){
                btn.disabled = false;
                btn.textContent = 'Generate Codes';
                status.style.background = '#f8d7da';
                status.style.color = '#721c24';
                status.textContent = 'Network error. Please try again.';
            });
    });

    document.getElementById('atvlm-insert-btn').addEventListener('click', function(){
        var generated = document.getElementById('atvlm-generated-codes').value;
        var textarea = document.getElementById('atvlm-codes-textarea');
        if(textarea.value.trim() !== ''){
            textarea.value = textarea.value.trim() + '\n' + generated;
        } else {
            textarea.value = generated;
        }
        var status = document.getElementById('atvlm-gen-status');
        var count = document.getElementById('atvlm-gen-total').textContent;
        status.style.background = '#d4edda';
        status.style.color = '#155724';
        status.textContent = count + ' codes inserted into Add New Codes. Click "Add Codes" to save.';
        textarea.focus();
    });

    document.getElementById('atvlm-copy-btn').addEventListener('click', function(){
        var codes = document.getElementById('atvlm-generated-codes').value;
        navigator.clipboard.writeText(codes).then(function(){
            var status = document.getElementById('atvlm-gen-status');
            status.style.background = '#d1ecf1';
            status.style.color = '#0c5460';
            status.textContent = 'Codes copied to clipboard.';
        });
    });
})();
