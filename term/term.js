(function () {
	"use strict";

	var MIN_COLS = 80;
	var MIN_ROWS = 24;
	var MAX_FONT = 18;
	var MIN_FONT = 6;

	var term = new Terminal({
		cursorBlink: true,
		scrollback: 2000,
		fontFamily: '"SF Mono", "PingFang SC", "PingFang TC", "Microsoft YaHei", Consolas, monospace',
		fontSize: MAX_FONT,
		theme: {
			background: "#000000",
			foreground: "#c8c8c8"
		}
	});

	var fitAddon = new FitAddon.FitAddon();
	term.loadAddon(fitAddon);

	var el = document.getElementById("terminal");
	var notice = document.getElementById("notice");
	var noticeText = document.getElementById("notice_text");
	var encoder = new TextEncoder();
	var ws = null;
	var connected = false;
	var timer = 0;

	term.open(el);
	el.addEventListener("click", function () { term.focus(); });

	// The browser closes the tab on Ctrl-W before the page sees the key, so the terminal
	// offers Alt-W as the same Ctrl-W the editor expects (its other binding is Ctrl-X)
	term.attachCustomKeyEventHandler(function (e) {
		if (e.type === "keydown" && e.altKey && !e.ctrlKey && !e.metaKey &&
			e.key.toLowerCase() === "w") {
			if (ws !== null && ws.readyState === WebSocket.OPEN) {
				ws.send(encoder.encode("\u0017"));
			}
			return false;
		}
		return true;
	});

	function endpoint() {
		var scheme = (location.protocol === "https:" ? "wss://" : "ws://");
		return scheme + location.host + "/wss";
	}

	function sendResize() {
		if (ws !== null && ws.readyState === WebSocket.OPEN) {
			ws.send("resize:" + term.cols + "x" + term.rows);
		}
	}

	// The server refuses a terminal below 80x24, so the font shrinks until the grid fits
	function fitToScreen() {
		var size;

		for (size = MAX_FONT; size >= MIN_FONT; size--) {
			term.options.fontSize = size;
			fitAddon.fit();
			if (term.cols >= MIN_COLS && term.rows >= MIN_ROWS) {
				break;
			}
		}
		sendResize();
		term.scrollToBottom();
	}

	function scheduleFit() {
		window.clearTimeout(timer);
		timer = window.setTimeout(fitToScreen, 120);
	}

	function showNotice(message) {
		connected = false;
		noticeText.textContent = message;
		notice.classList.add("show");
	}

	function connect() {
		try {
			ws = new WebSocket(endpoint());
		} catch (e) {
			showNotice("无法连接终端服务。");
			return;
		}

		ws.binaryType = "arraybuffer";

		ws.onopen = function () {
			connected = true;
			notice.classList.remove("show");
			fitToScreen();
			term.focus();
		};

		ws.onmessage = function (e) {
			if (typeof e.data === "string") {
				return;
			}
			term.write(new Uint8Array(e.data));
		};

		ws.onclose = function () {
			if (connected) {
				showNotice("连接已断开。");
			}
		};

		ws.onerror = function () {
			showNotice("连接终端服务失败。");
		};
	}

	term.onData(function (s) {
		if (ws !== null && ws.readyState === WebSocket.OPEN) {
			ws.send(encoder.encode(s));
		}
	});

	term.onBinary(function (s) {
		var bytes;

		if (ws === null || ws.readyState !== WebSocket.OPEN) {
			return;
		}
		bytes = new Uint8Array(s.length);
		for (var i = 0; i < s.length; i++) {
			bytes[i] = s.charCodeAt(i) & 0xff;
		}
		ws.send(bytes);
	});

	window.addEventListener("resize", scheduleFit);
	if (window.visualViewport) {
		window.visualViewport.addEventListener("resize", scheduleFit);
	}

	window.addEventListener("beforeunload", function (e) {
		if (connected) {
			e.preventDefault();
			e.returnValue = "";
		}
	});

	document.getElementById("notice_reload").addEventListener("click", function (e) {
		e.preventDefault();
		location.reload();
	});

	connect();
}());
