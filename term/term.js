(function () {
	"use strict";

	var MIN_COLS = 80;
	var MIN_ROWS = 24;
	var MAX_FONT = 18;
	var MIN_FONT = 6;

	var term = new Terminal({
		cursorBlink: true,
		scrollback: 2000,
		fontFamily: '"SF Mono", Consolas, "Cascadia Mono", "DejaVu Sans Mono", "Liberation Mono", monospace, "PingFang SC", "Microsoft YaHei"',
		fontSize: MAX_FONT,
		// Classic VGA palette: xterm's default Tango palette renders a black background as
		// grey, which turns the BBS art's \033[40m runs into visible blocks
		theme: {
			background: "#000000",
			foreground: "#c8c8c8",
			black: "#000000",
			red: "#800000",
			green: "#008000",
			yellow: "#808000",
			blue: "#000080",
			magenta: "#800080",
			cyan: "#008080",
			white: "#c0c0c0",
			brightBlack: "#808080",
			brightRed: "#ff0000",
			brightGreen: "#00ff00",
			brightYellow: "#ffff00",
			brightBlue: "#0000ff",
			brightMagenta: "#ff00ff",
			brightCyan: "#00ffff",
			brightWhite: "#ffffff"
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
