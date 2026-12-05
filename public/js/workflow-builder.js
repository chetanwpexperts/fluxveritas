(() => {
    "use strict";
    const rule = document.getElementById("builder-rule");
    const approval = document.getElementById("builder-approval");
    const note = document.getElementById("builder-rule-note");
    const decision = document.getElementById("builder-approval-note");
    const preview = document.getElementById("builder-preview");
    if (!rule || !approval || !note || !decision || !preview) return;
    function update() {
        const option = rule.options[rule.selectedIndex];
        const needsApproval = approval.value === "1";
        note.textContent = option && option.dataset.enabled === "no" ?
            "This rule is disabled. Enable it before expecting new alerts." :
            "Starts on a new alert, not every matching event.";
        decision.textContent = needsApproval ?
            "An owner must approve the run before it executes. Rejected runs stop here." :
            "The internal action is queued automatically; no external action is permitted.";
        preview.textContent = (option ? option.textContent : "New alert") +
            (needsApproval ? " → owner approval → review item" : " → automatic review item");
    }
    rule.addEventListener("change", update);
    approval.addEventListener("change", update);
    update();
})();
