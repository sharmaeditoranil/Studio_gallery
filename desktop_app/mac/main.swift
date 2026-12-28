// Studio Gallery for Mac. Shows the studio part of the website in its own window, so a change on the website shows here at once.
// The app adds what a page cannot do on a Mac: saving many originals into a chosen folder, normal downloads, printing and its own menu.
import AppKit
import WebKit
import UniformTypeIdentifiers

#if TEST
let SITE = "http://127.0.0.1:3500", HOSTS: Set<String> = ["127.0.0.1"]
#else
let SITE = "https://studiogallery.in", HOSTS: Set<String> = ["studiogallery.in", "www.studiogallery.in", "studiogallery.aiphotoflow.in"]
#endif
let NAME = "Studio Gallery"
func ours(_ u: URL?) -> Bool { guard let u, let h = u.host else { return false }; return HOSTS.contains(h) && (u.scheme == "https" || u.host == "127.0.0.1") }
func outside(_ u: URL?) { if let u, ["http", "https", "mailto", "tel", "whatsapp"].contains(u.scheme ?? "") { NSWorkspace.shared.open(u) } }
func clean(_ s: String) -> String { let t = s.components(separatedBy: CharacterSet(charactersIn: "/\\:*?\"<>|").union(.controlCharacters)).joined(separator: "_").trimmingCharacters(in: .whitespaces); return t.isEmpty || t == "." || t == ".." ? "file" : t }
func free(_ dir: URL, _ name: String) -> URL {
    var u = dir.appendingPathComponent(name), k = 1; let e = (name as NSString).pathExtension, b = (name as NSString).deletingPathExtension
    while FileManager.default.fileExists(atPath: u.path) { u = dir.appendingPathComponent("\(b) (\(k))" + (e.isEmpty ? "" : ".\(e)")); k += 1 }
    return u
}
struct Stop: Error {}

final class Page: NSObject, NSWindowDelegate, WKNavigationDelegate, WKUIDelegate, WKDownloadDelegate, WKScriptMessageHandlerWithReply {
    let win: NSWindow, web: WKWebView, main: Bool
    private var folder: URL?; private var saved: [ObjectIdentifier: URL] = [:]; private var closing = false; private var last: URL?

    init(_ given: WKWebViewConfiguration? = nil) {
        main = given == nil
        let c = given ?? WKWebViewConfiguration()
        c.applicationNameForUserAgent = "Version/18.0 Safari/605.1.15 StudioGalleryDesktop/1.0"
        c.preferences.javaScriptCanOpenWindowsAutomatically = true
        if #available(macOS 12.3, *) { c.preferences.isElementFullscreenEnabled = true }
        if #available(macOS 14.0, *) { c.preferences.inactiveSchedulingPolicy = .none }   // uploads go on behind other windows
        c.userContentController = WKUserContentController()
        c.userContentController.addUserScript(WKUserScript(source: """
        (() => { const call = (o) => webkit.messageHandlers.studio.postMessage(o);
          window.print = () => { call({ do: 'print' }); };
          window.StudioDesktop = { pick: () => call({ do: 'pick' }), save: (url, path) => call({ do: 'save', url, path }), show: () => call({ do: 'show' }) }; })();
        """, injectionTime: .atDocumentStart, forMainFrameOnly: true))
        web = WKWebView(frame: .zero, configuration: c)
        win = NSWindow(contentRect: NSRect(x: 0, y: 0, width: 1320, height: 860), styleMask: [.titled, .closable, .miniaturizable, .resizable], backing: .buffered, defer: false)
        super.init()
        c.userContentController.addScriptMessageHandler(self, contentWorld: .page, name: "studio")
        web.navigationDelegate = self; web.uiDelegate = self; web.allowsBackForwardNavigationGestures = true; web.allowsMagnification = true
        win.title = NAME; win.contentView = web; win.minSize = NSSize(width: 420, height: 560); win.isReleasedWhenClosed = false; win.delegate = self
        win.backgroundColor = NSColor(red: 0.11, green: 0.012, blue: 0.055, alpha: 1); win.titlebarAppearsTransparent = true; win.appearance = NSAppearance(named: .darkAqua); web.appearance = NSAppearance(named: .aqua)
        win.center(); if main { win.setFrameAutosaveName("main") }
        win.makeKeyAndOrderFront(nil)
    }
    func home() { web.load(URLRequest(url: URL(string: SITE + "/app")!)) }

    // ------------------------------------------------ where a link opens
    func webView(_ w: WKWebView, decidePolicyFor a: WKNavigationAction, decisionHandler done: @escaping (WKNavigationActionPolicy) -> Void) {
        let u = a.request.url
        if a.shouldPerformDownload { return done(.download) }
        guard a.targetFrame?.isMainFrame ?? false, let s = u?.scheme else { return done(.allow) }
        if ["about", "blob", "data"].contains(s) || ours(u) || (!main && (s == "https")) { return done(.allow) }   // a small window may show a payment page
        outside(u); done(.cancel)
    }
    func webView(_ w: WKWebView, decidePolicyFor r: WKNavigationResponse, decisionHandler done: @escaping (WKNavigationResponsePolicy) -> Void) {
        let d = (r.response as? HTTPURLResponse)?.value(forHTTPHeaderField: "Content-Disposition")?.lowercased() ?? ""
        done(!r.canShowMIMEType || d.hasPrefix("attachment") ? .download : .allow)
    }
    func webView(_ w: WKWebView, createWebViewWith c: WKWebViewConfiguration, for a: WKNavigationAction, windowFeatures f: WKWindowFeatures) -> WKWebView? {
        let u = a.request.url
        if let u, u.scheme != "about", !u.absoluteString.isEmpty, !ours(u) { outside(u); return nil }
        let p = Page(c); app.pages.append(p); p.win.setContentSize(NSSize(width: f.width?.doubleValue ?? 1100, height: f.height?.doubleValue ?? 800)); return p.web
    }
    func webViewDidClose(_ w: WKWebView) { closing = true; win.close() }
    func webView(_ w: WKWebView, didFinish n: WKNavigation!) { let t = web.title ?? ""; win.title = t.isEmpty || t == NAME ? NAME : t; last = web.url
        #if TEST
        if main { Test.go(self) }
        #endif
    }
    func webView(_ w: WKWebView, didFailProvisionalNavigation n: WKNavigation!, withError e: Error) {
        let e = e as NSError; if e.code == NSURLErrorCancelled || e.code == 102 || e.code == 204 { return }
        let to = (e.userInfo[NSURLErrorFailingURLStringErrorKey] as? String).flatMap { ours(URL(string: $0)) ? $0 : nil } ?? SITE + "/app"
        web.loadHTMLString("<meta name=viewport content='width=device-width'><title>\(NAME)</title><style>body{margin:0;height:100vh;display:grid;place-items:center;text-align:center;background:#1c030e;color:#fff;font:17px/1.6 -apple-system}h1{font-size:34px;margin:0 0 8px}a{display:inline-block;margin-top:24px;background:#ffb21a;color:#1c030e;font-weight:600;text-decoration:none;padding:13px 30px;border-radius:99px}</style><div><h1>No internet</h1>Please check your connection. Your photos are safe online.<br><a href=\"\(to.replacingOccurrences(of: "\"", with: "%22"))\">Try again</a></div>", baseURL: nil)
    }
    func webViewWebContentProcessDidTerminate(_ w: WKWebView) { if let last { web.load(URLRequest(url: last)) } else { home() } }

    // ------------------------------------------------ messages and file windows of the page
    private func box(_ m: String, _ b: [String]) -> NSAlert { let a = NSAlert(); a.messageText = NAME; a.informativeText = m; b.forEach { a.addButton(withTitle: $0) }; return a }
    func webView(_ w: WKWebView, runJavaScriptAlertPanelWithMessage m: String, initiatedByFrame f: WKFrameInfo, completionHandler done: @escaping () -> Void) { box(m, ["OK"]).beginSheetModal(for: win) { _ in done() } }
    func webView(_ w: WKWebView, runJavaScriptConfirmPanelWithMessage m: String, initiatedByFrame f: WKFrameInfo, completionHandler done: @escaping (Bool) -> Void) { box(m, ["OK", "Cancel"]).beginSheetModal(for: win) { done($0 == .alertFirstButtonReturn) } }
    func webView(_ w: WKWebView, runJavaScriptTextInputPanelWithPrompt m: String, defaultText t: String?, initiatedByFrame f: WKFrameInfo, completionHandler done: @escaping (String?) -> Void) {
        let a = box(m, ["OK", "Cancel"]), i = NSTextField(frame: NSRect(x: 0, y: 0, width: 280, height: 24)); i.stringValue = t ?? ""; a.accessoryView = i; a.window.initialFirstResponder = i
        a.beginSheetModal(for: win) { done($0 == .alertFirstButtonReturn ? i.stringValue : nil) }
    }
    func webView(_ w: WKWebView, runOpenPanelWith p: WKOpenPanelParameters, initiatedByFrame f: WKFrameInfo, completionHandler done: @escaping ([URL]?) -> Void) {
        let o = NSOpenPanel(); o.allowsMultipleSelection = p.allowsMultipleSelection; o.canChooseDirectories = p.allowsDirectories; o.canChooseFiles = !p.allowsDirectories
        o.beginSheetModal(for: win) { done($0 == .OK ? o.urls : nil) }
    }
    @available(macOS 12.0, *) func webView(_ w: WKWebView, requestMediaCapturePermissionFor o: WKSecurityOrigin, initiatedByFrame f: WKFrameInfo, type: WKMediaCaptureType, decisionHandler done: @escaping (WKPermissionDecision) -> Void) { done(HOSTS.contains(o.host) ? .prompt : .deny) }

    // ------------------------------------------------ one file: into Downloads
    func webView(_ w: WKWebView, navigationAction a: WKNavigationAction, didBecome d: WKDownload) { d.delegate = self }
    func webView(_ w: WKWebView, navigationResponse r: WKNavigationResponse, didBecome d: WKDownload) { d.delegate = self; if !main && last == nil { closing = true; win.orderOut(nil) } }
    func download(_ d: WKDownload, decideDestinationUsing r: URLResponse, suggestedFilename n: String, completionHandler done: @escaping (URL?) -> Void) {
        #if TEST
        let dir = Test.dir
        #else
        let dir = FileManager.default.urls(for: .downloadsDirectory, in: .userDomainMask)[0]
        #endif
        let u = free(dir, clean(n)); saved[ObjectIdentifier(d)] = u; done(u)
    }
    func downloadDidFinish(_ d: WKDownload) {
        guard let u = saved.removeValue(forKey: ObjectIdentifier(d)) else { return }
        DistributedNotificationCenter.default().post(name: .init("com.apple.DownloadFileFinished"), object: u.path); say("Saved in Downloads: \(u.lastPathComponent)", false)
    }
    func download(_ d: WKDownload, didFailWithError e: Error, resumeData: Data?) { saved[ObjectIdentifier(d)] = nil; say("The download stopped. Please try again.", true) }
    private func say(_ t: String, _ bad: Bool) { web.callAsyncJavaScript("window.SG && SG.toast && SG.toast(t, bad)", arguments: ["t": t, "bad": bad], in: nil, in: .page) }

    // ------------------------------------------------ many files: into a folder the person chooses (SG.downloadMany in assets/common.js)
    func userContentController(_ c: WKUserContentController, didReceive m: WKScriptMessage, replyHandler reply: @escaping (Any?, String?) -> Void) {
        guard m.frameInfo.isMainFrame, HOSTS.contains(m.frameInfo.securityOrigin.host), let b = m.body as? [String: Any] else { return reply(nil, "no") }
        switch b["do"] as? String {
        case "print": printPage(); reply(true, nil)
        case "pick":
            #if TEST
            folder = Test.dir; reply(true, nil)
            #else
            let o = NSOpenPanel(); o.canChooseDirectories = true; o.canChooseFiles = false; o.canCreateDirectories = true; o.prompt = "Save here"; o.message = "Choose where to save the photos and videos"
            o.beginSheetModal(for: win) { [weak self] r in self?.folder = r == .OK ? o.url : nil; reply(r == .OK, nil) }
            #endif
        case "show": if let folder { NSWorkspace.shared.open(folder) }; reply(true, nil)
        case "save":
            guard let folder, let s = b["url"] as? String, let u = URL(string: s), ours(u), let path = b["path"] as? [String], let name = path.last else { return reply(nil, "no") }
            web.configuration.websiteDataStore.httpCookieStore.getAllCookies { all in
                Task { do { reply(try await Self.fetch(u, all, path.dropLast().reduce(folder) { $0.appendingPathComponent(clean($1)) }, clean(name)), nil) } catch { reply(nil, "failed") } }
            }
        default: reply(nil, "no")
        }
    }
    private static func fetch(_ u: URL, _ cookies: [HTTPCookie], _ dir: URL, _ name: String) async throws -> String {
        let k = URLSessionConfiguration.ephemeral; cookies.forEach { k.httpCookieStorage?.setCookie($0) }; k.timeoutIntervalForRequest = 90
        let s = URLSession(configuration: k); defer { s.finishTasksAndInvalidate() }
        let (tmp, r) = try await s.download(from: u); defer { try? FileManager.default.removeItem(at: tmp) }
        guard let h = r as? HTTPURLResponse, h.statusCode == 200 else { throw Stop() }
        var n = name; let e = (n as NSString).pathExtension.lowercased()
        if h.mimeType == "video/mp4", ["mov", "avi", "mts", "m2ts", "mkv", "wmv", "3gp"].contains(e) { n = (n as NSString).deletingPathExtension + ".mp4" }   // videos come back as MP4
        try FileManager.default.createDirectory(at: dir, withIntermediateDirectories: true)
        let to = free(dir, n); try FileManager.default.moveItem(at: tmp, to: to); return to.lastPathComponent
    }

    @objc func printPage() {
        let i = NSPrintInfo.shared.copy() as! NSPrintInfo; i.horizontalPagination = .fit; i.topMargin = 20; i.bottomMargin = 20; i.leftMargin = 20; i.rightMargin = 20
        let o = web.printOperation(with: i); o.view?.frame = web.bounds; o.runModal(for: win, delegate: nil, didRun: nil, contextInfo: nil)
    }
    // Closing while photos are still uploading asks first
    func windowShouldClose(_ w: NSWindow) -> Bool {
        if closing { return true }
        web.evaluateJavaScript("!!window.onbeforeunload") { [self] r, _ in
            if (r as? Bool) != true { closing = true; return win.close() }
            let a = box("Uploads are still running. If you close now, the rest is not uploaded.", ["Keep uploading", "Close"]); a.beginSheetModal(for: win) { if $0 == .alertSecondButtonReturn { self.closing = true; self.win.close() } }
        }
        return false
    }
    func windowWillClose(_ n: Notification) { web.stopLoading(); web.loadHTMLString("", baseURL: nil); web.configuration.userContentController.removeAllScriptMessageHandlers(); app.pages.removeAll { $0 === self }; if app.pages.isEmpty { NSApp.terminate(nil) } }
}

final class App: NSObject, NSApplicationDelegate {
    var pages: [Page] = []; private var stay: NSObjectProtocol?
    var now: Page? { pages.first { $0.win.isKeyWindow } ?? pages.first }
    func applicationDidFinishLaunching(_ n: Notification) {
        menu(); let p = Page(); pages = [p]; p.home(); NSApp.activate(ignoringOtherApps: true)
        stay = ProcessInfo.processInfo.beginActivity(options: .userInitiatedAllowingIdleSystemSleep, reason: "Uploads")
    }
    func applicationShouldTerminateAfterLastWindowClosed(_ a: NSApplication) -> Bool { true }
    func applicationShouldHandleReopen(_ a: NSApplication, hasVisibleWindows v: Bool) -> Bool { now?.win.makeKeyAndOrderFront(nil); return true }
    func applicationShouldTerminate(_ a: NSApplication) -> NSApplication.TerminateReply { if pages.isEmpty { return .terminateNow }; pages.forEach { $0.win.performClose(nil) }; return .terminateCancel }
    @objc func reload() { now?.web.url?.scheme == "https" || now?.web.url?.host == "127.0.0.1" ? _ = now?.web.reload() : now?.home() }
    @objc func back() { now?.web.goBack() }
    @objc func forward() { now?.web.goForward() }
    @objc func start() { now?.home() }
    @objc func bigger() { if let w = now?.web { w.pageZoom = min(2.5, w.pageZoom + 0.1) } }
    @objc func smaller() { if let w = now?.web { w.pageZoom = max(0.5, w.pageZoom - 0.1) } }
    @objc func normal() { now?.web.pageZoom = 1 }
    @objc func printIt() { now?.printPage() }
    @objc func help() { outside(URL(string: SITE + "/contact")) }
    private func menu() {
        let bar = NSMenu(); NSApp.mainMenu = bar
        func add(_ t: String, _ l: [(String, Selector?, String, NSEvent.ModifierFlags)]) -> NSMenu { let i = NSMenuItem(), m = NSMenu(title: t); i.submenu = m; bar.addItem(i); for (n, s, k, f) in l { if n == "-" { m.addItem(.separator()); continue }; let x = NSMenuItem(title: n, action: s, keyEquivalent: k); x.keyEquivalentModifierMask = f; if let s, responds(to: s) { x.target = self }; m.addItem(x) }; return m }
        let c = NSEvent.ModifierFlags.command
        _ = add(NAME, [("About \(NAME)", #selector(NSApplication.orderFrontStandardAboutPanel(_:)), "", c), ("-", nil, "", c), ("Hide \(NAME)", #selector(NSApplication.hide(_:)), "h", c), ("Hide Others", #selector(NSApplication.hideOtherApplications(_:)), "h", [.command, .option]), ("-", nil, "", c), ("Quit \(NAME)", #selector(NSApplication.terminate(_:)), "q", c)])
        _ = add("File", [("Home", #selector(start), "1", c), ("Print…", #selector(printIt), "p", c), ("Close Window", #selector(NSWindow.performClose(_:)), "w", c)])
        _ = add("Edit", [("Undo", Selector(("undo:")), "z", c), ("Redo", Selector(("redo:")), "z", [.command, .shift]), ("-", nil, "", c), ("Cut", #selector(NSText.cut(_:)), "x", c), ("Copy", #selector(NSText.copy(_:)), "c", c), ("Paste", #selector(NSText.paste(_:)), "v", c), ("Select All", #selector(NSText.selectAll(_:)), "a", c)])
        _ = add("View", [("Reload", #selector(reload), "r", c), ("Back", #selector(back), "[", c), ("Forward", #selector(forward), "]", c), ("-", nil, "", c), ("Bigger", #selector(bigger), "+", c), ("Smaller", #selector(smaller), "-", c), ("Normal Size", #selector(normal), "0", c), ("-", nil, "", c), ("Enter Full Screen", #selector(NSWindow.toggleFullScreen(_:)), "f", [.command, .control])])
        NSApp.windowsMenu = add("Window", [("Minimize", #selector(NSWindow.performMiniaturize(_:)), "m", c), ("Zoom", #selector(NSWindow.performZoom(_:)), "", c)])
        NSApp.helpMenu = add("Help", [("Contact \(NAME)", #selector(help), "", c)])
    }
}

#if TEST
/// Test build only: runs the steps of SG_STEPS (one JavaScript body on each line), prints each answer and takes a picture after each one.
enum Test {
    static let dir = URL(fileURLWithPath: ProcessInfo.processInfo.environment["SG_OUT"] ?? NSTemporaryDirectory()); static var began = false
    static func go(_ p: Page) {
        if began { return }; began = true
        let steps = (try? String(contentsOfFile: ProcessInfo.processInfo.environment["SG_STEPS"] ?? "", encoding: .utf8))?.split(separator: "\n").map(String.init) ?? []
        Task { @MainActor in
            for (i, s) in steps.enumerated() {
                do { let r = try await p.web.callAsyncJavaScript(s, arguments: [:], in: nil, contentWorld: .page); print("step \(i):", r ?? "-") } catch { print("step \(i): ERROR", error.localizedDescription) }
                try? await Task.sleep(nanoseconds: 1_600_000_000)
                for (k, q) in app.pages.enumerated() { if let im = try? await q.web.takeSnapshot(configuration: nil), let t = im.tiffRepresentation, let b = NSBitmapImageRep(data: t)?.representation(using: .png, properties: [:]) { try? b.write(to: dir.appendingPathComponent("step\(i)\(k > 0 ? "-window\(k)" : "").png")) } }
            }
            print("windows:", app.pages.count); fflush(stdout); exit(0)
        }
    }
}
#endif

let app = App()
NSApplication.shared.setActivationPolicy(.regular)
NSApp.delegate = app
NSApp.run()
