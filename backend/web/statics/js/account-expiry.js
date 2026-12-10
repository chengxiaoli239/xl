(function () {
    'use strict';
    var notice = document.getElementById('xl-expiry-notice');
    if (!notice) return;

    var dialog = document.getElementById('xl-expiry-dialog');
    var track = notice.querySelector('.xl-expiry-track span');
    var accounts = JSON.parse(notice.dataset.accounts);
    var serverOffset = Number(notice.dataset.now) * 1000 - Date.now();
    var windowMs = 48 * 60 * 60 * 1000;
    var storageKey = 'xl-account-expiry:' + notice.dataset.uid;
    var seen = {day: '', accounts: []};
    var timer;

    function beijingTime(ms) {
        return new Date(ms + 8 * 3600000).toISOString().slice(0, 16).replace('T', ' ');
    }

    function showDetails() {
        if (typeof dialog.showModal === 'function') {
            if (!dialog.open) dialog.showModal();
        } else {
            window.alert(notice.title);
        }
    }

    function refresh() {
        clearTimeout(timer);
        var now = Date.now() + serverOffset;
        var today = beijingTime(now).slice(0, 10);
        var next = Date.parse(today + 'T00:00:00+08:00') + 86400000;
        var labels = [];
        var versions = [];
        accounts.forEach(function (account) {
            var end = Number(account.expire_time) * 1000;
            if (end <= now) return;
            if (end - now > windowMs) {
                next = Math.min(next, end - windowMs);
                return;
            }
            next = Math.min(next, end);
            labels.push((account.sys_name || '盘口账号 #' + account.id) + ' · ' + beijingTime(end) + ' 到期');
            versions.push(account.id + '-' + account.expire_time);
        });
        notice.hidden = !labels.length;
        if (labels.length) {
            track.textContent = labels.join('　｜　');
            track.style.setProperty('--xl-expiry-duration', Math.max(12, track.textContent.length / 3) + 's');
            notice.title = labels.join('\n');
            notice.setAttribute('aria-label', '查看账号到期时间：' + track.textContent);
            var list = dialog.querySelector('ul');
            list.textContent = '';
            labels.forEach(function (label) {
                var item = document.createElement('li');
                item.textContent = label;
                list.appendChild(item);
            });
            if (!document.hidden) {
                try {
                    var saved = JSON.parse(localStorage.getItem(storageKey));
                    if (saved && saved.day === today && Array.isArray(saved.accounts)) seen = saved;
                } catch (error) {}
                if (seen.day !== today) seen = {day: today, accounts: []};
                if (versions.some(function (version) { return seen.accounts.indexOf(version) < 0; })) {
                    showDetails();
                    seen.accounts = Array.from(new Set(seen.accounts.concat(versions)));
                    try { localStorage.setItem(storageKey, JSON.stringify(seen)); } catch (error) {}
                }
            }
        } else if (dialog.open) {
            dialog.close();
        }
        timer = setTimeout(refresh, Math.max(1, next - now));
    }

    notice.addEventListener('click', showDetails);
    document.addEventListener('visibilitychange', function () { if (!document.hidden) refresh(); });
    refresh();
})();
