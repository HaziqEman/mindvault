import KnowledgeGraph from './components/KnowledgeGraph';
import React, { useState, useRef, useEffect } from 'react';
import ReactMarkdown from 'react-markdown';
import remarkGfm from 'remark-gfm';
import { createRoot } from 'react-dom/client';
import {
    Upload,
    Trash2,
    LayoutDashboard,
    FolderOpen,
    MessageSquare,
    Settings,
    Search,
    Bell,
    Plus,
    Sparkles,
    FileText,
    Clock,
    ArrowUpRight,
    BookOpen,
    MoreHorizontal,
    Menu,
    Network
} from 'lucide-react';

import '../css/app.css';

function App() {
    const [conversations, setConversations] = useState([]);
    const [conversationId, setConversationId] = useState(null);
    const chatEndRef = useRef(null);
    const [activePage, setActivePage] = useState('Dashboard');
    const [search, setSearch] = useState('');
    const [uploadedFiles, setUploadedFiles] = useState([]);
    const [loading, setLoading] = useState(true);
    //Stores matching document chunks
    const [searchResults, setSearchResults] = useState([]);
    //Tracks whether a search is running
    const [searchLoading, setSearchLoading] = useState(false);
    const [searchError, setSearchError] = useState('');//Stores search errors
    const [hasSearched, setHasSearched] = useState(false);
    const [chatMessages, setChatMessages] = useState([]);
    const [chatInput, setChatInput] = useState('');
    const [chatLoading, setChatLoading] = useState(false);
    const [chatError, setChatError] = useState('');
    useEffect(() => {
        chatEndRef.current?.scrollIntoView({
            behavior: 'smooth',
        });
    }, [chatMessages, chatLoading]);

    const fileInputRef = useRef(null);
    const handleSemanticSearch = async () => {
        if (!search.trim()) return;

        //setHasSearched(false) resets the previous search status.
        //setHasSearched(true) tells React that a search has successfully completed.
        //We can now distinguish between a user who hasn't searched and one whose search returned zero results.
        setSearchLoading(true);
        setSearchError('');
        setSearchResults([]);
        setHasSearched(false);

        try {
            const response = await fetch('/search', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector(
                        'meta[name="csrf-token"]'
                    ).content,
                    'Accept': 'application/json',
                },
                body: JSON.stringify({
                    query: search,
                }),
            });

            const data = await response.json();

            if (!response.ok) {
                throw new Error(data.message || 'Search failed');
            }

            setSearchResults(data.results);
            setHasSearched(true);

        } catch (error) {
            setSearchError(error.message);
        } finally {
            setSearchLoading(false);
        }
    };
    const handleNewChat = () => {
        setChatMessages([]);
        setChatInput('');
        setChatError('');
        setConversationId(null);
    };
    const handleOpenConversation = (conversation) => {
        setConversationId(conversation.id);

        setChatMessages(
            conversation.messages.map(message => ({
                role: message.role,
                content: message.content,
                sources: message.sources || [],
            }))
        );

        setChatError('');
        setActivePage('AI Chat');
    };
    const fetchConversations = async () => {
        try {
            const response = await fetch('/conversations');

            if (!response.ok) {
                throw new Error('Failed to fetch conversations');
            }

            const data = await response.json();

            setConversations(data);
        } catch (error) {
            console.error('Error fetching conversations:', error);
        }
    };
    const handleChatSubmit = async (event) => {
        event.preventDefault();

        if (!chatInput.trim() || chatLoading) return;

        const question = chatInput.trim();

        setChatMessages(previous => [
            ...previous,
            { role: 'user', content: question }
        ]);

        setChatInput('');
        setChatLoading(true);
        setChatError('');

        try {
            const response = await fetch('/chat', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector(
                        'meta[name="csrf-token"]'
                    ).content,
                    'Accept': 'application/json',
                },
                body: JSON.stringify({
                    query: question,
                    conversation_id: conversationId,
                }),
            });

            const data = await response.json();



            if (!response.ok) {
                throw new Error(data.message || 'Chat request failed');
            }


            setConversationId(data.conversation_id);
            await fetchConversations();

            setChatMessages(previous => [
                ...previous,
                {
                    role: 'assistant',
                    content: data.answer,
                    sources: data.sources || [],
                },
            ]);

        } catch (error) {
            setChatError(error.message);
        } finally {
            setChatLoading(false);
        }
    };
    const handleFileUpload = async (event) => {
        const files = Array.from(event.target.files);

        for (const file of files) {
            const formData = new FormData();
            formData.append('file', file);

            try {
                const response = await fetch('/documents', {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector(
                            'meta[name="csrf-token"]'
                        ).content,
                        'Accept': 'application/json',
                    },
                    body: formData,
                });

                const result = await response.json();

                if (!response.ok) {
                    throw new Error(
                        result.message || 'Upload failed'
                    );
                }

                await fetchDocuments();

                alert(`${file.name} uploaded successfully!`);

            } catch (error) {
                alert(`Upload failed: ${error.message}`);
            }
        }

        event.target.value = '';
    };

    const removeFile = async (id) => {
        try {
            const response = await fetch(`/documents/${id}`, {
                method: 'DELETE',
                headers: {
                    'X-CSRF-TOKEN': document.querySelector(
                        'meta[name="csrf-token"]'
                    ).content,
                    'Accept': 'application/json',
                },
            });

            if (!response.ok) {
                throw new Error('Failed to delete document');
            }

            setUploadedFiles(previous =>
                previous.filter(file => file.id !== id)
            );

        } catch (error) {
            alert(error.message);
        }
    };

    const handleDeleteConversation = async (id) => {
        const confirmed = window.confirm(
            'Are you sure you want to delete this conversation?'
        );

        if (!confirmed) return;

        try {
            const response = await fetch(`/conversations/${id}`, {
                method: 'DELETE',
            });

            if (!response.ok) {
                throw new Error('Failed to delete conversation');
            }

            await fetchConversations();

            if (conversationId === id) {
                handleNewChat();
            }
        } catch (error) {
            console.error('Error deleting conversation:', error);
        }
    };

    const navigation = [
        { name: 'Dashboard', icon: LayoutDashboard },
        { name: 'My Knowledge', icon: FolderOpen },
        { name: 'AI Chat', icon: MessageSquare },
        { name: 'Knowledge Graph', icon: Network },
    ];

    const fetchDocuments = async () => {
        try {
            const response = await fetch('/documents', {
                headers: {
                    'Accept': 'application/json',
                },
            });

            if (!response.ok) {
                throw new Error('Could not retrieve documents');
            }

            const data = await response.json();

            setUploadedFiles(data);
        } catch (error) {
            console.error(error);
        } finally {
            setLoading(false);
        }
    };

    useEffect(() => {
        fetchDocuments();
        fetchConversations();
    }, []);

    const filteredDocuments = uploadedFiles.filter(doc =>
        doc.original_name.toLowerCase().includes(search.toLowerCase())
    );

    return (
        <div className="min-h-screen bg-[#f8f9fc] text-slate-800">

            {/* Sidebar */}
            <aside className="fixed left-0 top-0 z-20 hidden h-screen w-64 border-r border-slate-200 bg-white p-6 md:flex md:flex-col">

                <div className="mb-12 flex items-center gap-3">
                    <div className="flex h-10 w-10 items-center justify-center rounded-xl bg-indigo-600 text-white">
                        <BookOpen size={22} />
                    </div>
                    <div>
                        <h1 className="text-xl font-bold tracking-tight">
                            MindVault
                        </h1>
                        <p className="text-xs text-slate-400">
                            Your second brain
                        </p>
                    </div>
                </div>

                <p className="mb-4 text-xs font-semibold uppercase tracking-wider text-slate-400">
                    Workspace
                </p>

                <nav className="space-y-2">
                    {navigation.map(item => {
                        const Icon = item.icon;
                        const active = activePage === item.name;

                        return (
                            <button
                                key={item.name}
                                onClick={() => setActivePage(item.name)}
                                className={`flex w-full items-center gap-3 rounded-xl px-4 py-3 text-sm font-medium transition ${active
                                    ? 'bg-indigo-50 text-indigo-600'
                                    : 'text-slate-500 hover:bg-slate-50'
                                    }`}
                            >
                                <Icon size={19} />
                                {item.name}
                            </button>
                        );
                    })}
                </nav>

                <div className="mt-auto">
                    <button
                        onClick={() => setActivePage('Settings')}
                        className="flex w-full items-center gap-3 rounded-xl px-4 py-3 text-sm text-slate-500 hover:bg-slate-50"
                    >
                        <Settings size={19} />
                        Settings
                    </button>

                    <div className="mt-5 rounded-2xl bg-indigo-50 p-4">
                        <Sparkles className="mb-3 text-indigo-600" size={22} />
                        <p className="text-sm font-semibold text-slate-800">
                            Your knowledge, connected.
                        </p>
                        <p className="mt-1 text-xs leading-5 text-slate-500">
                            Save what you learn. Discover what you know.
                        </p>
                    </div>
                </div>
            </aside>

            {/* Main content */}
            <main className="md:ml-64">

                {/* Top navigation */}
                <header className="sticky top-0 z-10 flex items-center justify-between border-b border-slate-200 bg-white/90 px-5 py-4 backdrop-blur md:px-10">
                    <div className="flex items-center gap-3">
                        <Menu className="text-slate-500 md:hidden" />
                        <span className="text-sm text-slate-400">
                            Workspace / <span className="font-semibold text-slate-700">{activePage}</span>
                        </span>
                    </div>

                    <div className="flex items-center gap-4">
                        <button className="relative text-slate-500">
                            <Bell size={20} />
                            <span className="absolute -right-1 -top-1 h-2 w-2 rounded-full bg-indigo-500"></span>
                        </button>

                        <div className="flex h-9 w-9 items-center justify-center rounded-full bg-indigo-100 text-sm font-bold text-indigo-600">
                            M
                        </div>
                    </div>
                </header>

                <div className="mx-auto max-w-7xl p-5 md:p-10">
                    {activePage === 'AI Chat' ? (

                        <section className="flex min-h-[75vh] flex-col gap-6 md:flex-row">

                            {/* Left Sidebar */}
                            <aside className="flex w-full shrink-0 flex-col rounded-2xl border border-slate-200 bg-white p-5 md:w-72">

                                {/* Sidebar Header */}
                                <div className="mb-5 flex items-center justify-between">
                                    <h3 className="text-sm font-semibold text-slate-700">
                                        Chat History
                                    </h3>

                                    <button
                                        onClick={handleNewChat}
                                        className="rounded-lg bg-indigo-50 px-3 py-2 text-xs font-semibold text-indigo-600 transition hover:bg-indigo-100"
                                    >
                                        + New Chat
                                    </button>
                                </div>

                                {/* Conversation List */}
                                <div className="max-h-[60vh] space-y-2 overflow-y-auto pr-1">

                                    {conversations.length === 0 ? (
                                        <p className="py-4 text-sm text-slate-400">
                                            No saved conversations yet.
                                        </p>
                                    ) : (
                                        conversations.map(conversation => (
                                            <div
                                                key={conversation.id}
                                                className={`group flex items-center gap-2 rounded-xl transition ${conversationId === conversation.id
                                                    ? 'bg-indigo-100 text-indigo-700'
                                                    : 'bg-slate-50 text-slate-600 hover:bg-indigo-50'
                                                    }`}
                                            >
                                                {/* Open Conversation */}
                                                <button
                                                    onClick={() => handleOpenConversation(conversation)}
                                                    className="min-w-0 flex-1 px-4 py-3 text-left"
                                                >
                                                    <div className="truncate text-sm font-medium">
                                                        {conversation.title}
                                                    </div>

                                                    <div className="mt-1 text-xs text-slate-400">
                                                        {conversation.messages.length} messages
                                                    </div>
                                                </button>

                                                {/* Delete Conversation */}
                                                <button
                                                    onClick={() => handleDeleteConversation(conversation.id)}
                                                    className="mr-2 rounded-lg p-2 text-slate-400 opacity-0 transition hover:bg-red-100 hover:text-red-500 group-hover:opacity-100"
                                                    title="Delete conversation"
                                                >
                                                    <Trash2 size={16} />
                                                </button>
                                            </div>
                                        ))
                                    )}

                                </div>

                            </aside>
                            {/* Main Chat Area */}
                            <div className="flex min-w-0 flex-1 flex-col">

                                {/* Chat Header */}
                                <div className="mb-6 flex items-center justify-between">
                                    <div className="flex items-center gap-3">
                                        <div className="rounded-xl bg-indigo-100 p-3 text-indigo-600">
                                            <Sparkles size={24} />
                                        </div>

                                        <div>
                                            <h2 className="text-2xl font-bold text-slate-900">
                                                MindVault AI
                                            </h2>

                                            <p className="text-sm text-slate-500">
                                                Ask questions about your uploaded knowledge.
                                            </p>
                                        </div>
                                    </div>

                                    <button
                                        onClick={handleNewChat}
                                        className="rounded-xl border border-slate-200 bg-white px-4 py-2 text-sm font-medium text-slate-600 transition hover:bg-slate-50"
                                    >
                                        + New Chat
                                    </button>
                                </div>



                                {/* Chat Messages */}
                                <div className="flex-1 space-y-5 overflow-y-auto rounded-2xl border border-slate-200 bg-white p-6">

                                    {chatMessages.length === 0 && (
                                        <div className="flex flex-1 flex-col items-center justify-center py-16 text-center">

                                            <div className="mb-5 rounded-2xl bg-indigo-100 p-5 text-indigo-600">
                                                <Sparkles size={36} />
                                            </div>

                                            <h3 className="mb-2 text-2xl font-bold text-slate-900">
                                                Welcome to MindVault AI
                                            </h3>

                                            <p className="mb-8 max-w-md text-sm leading-6 text-slate-500">
                                                Ask questions about your uploaded documents.
                                                I'll find relevant information and provide answers with sources.
                                            </p>

                                            <div className="grid w-full max-w-2xl gap-3 sm:grid-cols-2">

                                                {[
                                                    "What information is available in my uploaded documents?",
                                                    "Who are the people mentioned in my documents?",
                                                    "Summarize my internship logbook.",
                                                    "What organization did the student intern at?"
                                                ].map((question, index) => (
                                                    <button
                                                        key={index}
                                                        onClick={() => setChatInput(question)}
                                                        className="rounded-xl border border-slate-200 bg-white p-4 text-left text-sm text-slate-700 transition hover:border-indigo-300 hover:bg-indigo-50"
                                                    >
                                                        {question}
                                                    </button>
                                                ))}

                                            </div>
                                        </div>
                                    )}

                                    {chatMessages.map((message, index) => (
                                        <div
                                            key={index}
                                            className={`flex ${message.role === 'user'
                                                ? 'justify-end'
                                                : 'justify-start'
                                                }`}
                                        >
                                            <div
                                                className={`max-w-[85%] p-5 ${message.role === 'user'
                                                    ? 'rounded-2xl bg-indigo-600 text-white'
                                                    : 'rounded-2xl bg-white text-slate-800'
                                                    }`}
                                            >
                                                <div className="whitespace-pre-wrap text-sm leading-6">
                                                    {message.role === 'assistant' ? (
                                                        <div className="ai-chat-markdown">
                                                            <ReactMarkdown remarkPlugins={[remarkGfm]}>
                                                                {message.content}
                                                            </ReactMarkdown>
                                                        </div>
                                                    ) : (
                                                        message.content
                                                    )}
                                                </div>

                                                {message.sources?.length > 0 && (
                                                    <div className="mt-6 border-t border-slate-200 pt-4">
                                                        <div className="mb-3 flex items-center gap-2 text-xs font-semibold text-slate-500">
                                                            <FileText size={14} />
                                                            Sources ({message.sources.length})
                                                        </div>

                                                        <div className="space-y-2">
                                                            {message.sources.map((source, sourceIndex) => (
                                                                <div
                                                                    key={sourceIndex}
                                                                    className="rounded-xl border border-slate-200 bg-slate-50 p-3"
                                                                >
                                                                    <div className="flex items-start gap-3">
                                                                        <div className="rounded-lg bg-indigo-100 p-2 text-indigo-600">
                                                                            <FileText size={16} />
                                                                        </div>

                                                                        <div className="min-w-0 flex-1">
                                                                            <p className="truncate text-xs font-semibold text-slate-700">
                                                                                {source.document_name}
                                                                            </p>

                                                                            <p className="mt-1 text-xs leading-5 text-slate-500">
                                                                                {source.content.length > 220
                                                                                    ? source.content.substring(0, 220) + '...'
                                                                                    : source.content}
                                                                            </p>
                                                                        </div>
                                                                    </div>
                                                                </div>
                                                            ))}
                                                        </div>
                                                    </div>
                                                )}
                                            </div>
                                        </div>
                                    ))}

                                    {chatLoading && (
                                        <div className="flex items-center gap-3 px-4 py-3">
                                            <div className="flex gap-1">
                                                <span className="typing-dot"></span>
                                                <span className="typing-dot"></span>
                                                <span className="typing-dot"></span>
                                            </div>

                                            <span className="text-sm text-gray-500">
                                                MindVault is thinking...
                                            </span>
                                        </div>

                                    )}

                                    <div ref={chatEndRef} />

                                </div>

                                {/* Chat Error */}
                                {chatError && (
                                    <p className="mt-3 text-sm text-red-500">
                                        {chatError}
                                    </p>
                                )}

                                {/* Chat Input */}
                                <form
                                    onSubmit={handleChatSubmit}

                                    className="mt-5 flex items-center gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm"
                                >
                                    <input
                                        value={chatInput}
                                        onChange={(e) => setChatInput(e.target.value)}
                                        placeholder="Ask MindVault about your documents..."
                                        className="w-full bg-transparent text-sm outline-none"
                                        disabled={chatLoading}
                                    />

                                    <button
                                        type="submit"
                                        disabled={chatLoading || !chatInput.trim()}
                                        className={`rounded-xl px-5 py-3 font-medium transition ${chatLoading || !chatInput.trim()
                                            ? 'cursor-not-allowed bg-slate-300 text-slate-500'
                                            : 'bg-indigo-600 text-white hover:bg-indigo-700'
                                            }`}
                                    >
                                        {chatLoading ? 'Generating...' : 'Send'}
                                    </button>
                                </form>

                            </div>

                        </section>



                    ) : activePage === 'Knowledge Graph' ? (
                        <KnowledgeGraph />
                    ) : (
                        <>
                            {/* Welcome */}
                            <section className="mb-9 flex flex-col justify-between gap-5 sm:flex-row sm:items-center">
                                <div>
                                    <p className="mb-2 text-sm font-medium text-indigo-600">
                                        YOUR PERSONAL KNOWLEDGE SPACE
                                    </p>
                                    <h2 className="text-3xl font-bold tracking-tight text-slate-900">
                                        Welcome back.
                                    </h2>
                                    <p className="mt-2 text-sm text-slate-500">
                                        Everything you've learned, organised in one place.
                                    </p>
                                </div>

                                <button
                                    className="flex items-center justify-center gap-2 rounded-xl bg-indigo-600 px-5 py-3 text-sm font-semibold text-white shadow-lg shadow-indigo-200 transition hover:bg-indigo-700"
                                    onClick={() => fileInputRef.current?.click()}
                                >
                                    <Plus size={18} />
                                    Add knowledge
                                </button>
                                <input
                                    ref={fileInputRef}
                                    type="file"
                                    accept=".pdf,.docx,.txt"
                                    multiple
                                    hidden
                                    onChange={handleFileUpload}
                                />
                            </section>

                            {/* Statistics */}
                            <section className="mb-9 grid grid-cols-1 gap-4 sm:grid-cols-3">
                                {[
                                    { label: 'Total documents', value: String(uploadedFiles.length), icon: FileText },
                                    { label: 'Knowledge collections', value: '4', icon: FolderOpen },
                                    { label: 'AI conversations', value: '8', icon: MessageSquare },
                                ].map((stat) => {
                                    const Icon = stat.icon;

                                    return (
                                        <div key={stat.label} className="rounded-2xl border border-slate-200 bg-white p-5">
                                            <div className="mb-4 flex items-center justify-between">
                                                <span className="text-sm text-slate-500">
                                                    {stat.label}
                                                </span>
                                                <Icon size={19} className="text-indigo-500" />
                                            </div>
                                            <h3 className="text-3xl font-bold text-slate-900">
                                                {stat.value}
                                            </h3>
                                        </div>
                                    );
                                })}
                            </section>

                            {/* Search */}
                            <section className="mb-8">
                                <div className="flex items-center gap-3 rounded-2xl border border-slate-200 bg-white px-5 py-4 shadow-sm">
                                    <Search size={20} className="text-slate-400" />

                                    <input
                                        value={search}
                                        onChange={(e) => setSearch(e.target.value)}
                                        onKeyDown={(e) => {
                                            if (e.key === 'Enter') {
                                                handleSemanticSearch();

                                            }
                                        }}
                                        placeholder="Ask something about your documents..."
                                        className="w-full bg-transparent text-sm outline-none placeholder:text-slate-400"
                                    />

                                    <button
                                        onClick={handleSemanticSearch}
                                        disabled={searchLoading || !search.trim()}
                                        className="rounded-xl bg-indigo-600 px-4 py-2 text-sm font-medium text-white transition hover:bg-indigo-700 disabled:cursor-not-allowed disabled:opacity-50"
                                    >
                                        {searchLoading ? 'Searching...' : 'Search'}
                                    </button>
                                </div>
                            </section>

                            {/* Semantic Search Results */}
                            {searchLoading && (
                                <p className="mb-4 text-sm text-slate-500">
                                    Searching your knowledge...
                                </p>
                            )}

                            {searchError && (
                                <p className="mb-4 text-sm text-red-500">
                                    {searchError}
                                </p>
                            )}

                            {searchResults.length > 0 && (
                                <section className="mb-8 space-y-4">
                                    <h2 className="text-lg font-semibold text-slate-800">
                                        Search Results
                                    </h2>

                                    {searchResults.map((result, index) => (
                                        <div
                                            key={index}
                                            className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm"
                                        >
                                            <div className="mb-2 flex items-center justify-between">
                                                <h3 className="font-medium text-slate-800">
                                                    {result.document_name}
                                                </h3>

                                                <span className="text-xs text-indigo-600">
                                                    Similarity: {(result.similarity * 100).toFixed(1)}%
                                                </span>
                                            </div>

                                            <p className="text-sm leading-6 text-slate-600">
                                                {result.content}
                                            </p>
                                        </div>
                                    ))}


                                </section>
                            )}

                            {/* No Search Results */}
                            {hasSearched && searchResults.length === 0 && !searchLoading && !searchError && (
                                <div className="mb-8 rounded-2xl border border-slate-200 bg-white p-8 text-center">
                                    <Search
                                        size={32}
                                        className="mx-auto mb-3 text-slate-400"
                                    />

                                    <h3 className="font-semibold text-slate-800">
                                        No relevant results found
                                    </h3>

                                    <p className="mt-2 text-sm text-slate-500">
                                        Try using different keywords or asking your question another way.
                                    </p>
                                </div>
                            )}

                            {/* Documents and AI panel */}
                            <section className="grid grid-cols-1 gap-6 lg:grid-cols-3">

                                {/* Recent documents */}
                                <div className="rounded-2xl border border-slate-200 bg-white p-6 lg:col-span-2">
                                    <div className="mb-6 flex items-center justify-between">
                                        <div>
                                            <h3 className="font-bold text-slate-900">
                                                Recent knowledge
                                            </h3>
                                            <p className="mt-1 text-xs text-slate-400">
                                                Your recently added materials
                                            </p>
                                        </div>

                                        <button
                                            onClick={() => setActivePage('My Knowledge')}
                                            className="text-sm font-semibold text-indigo-600 hover:text-indigo-700"
                                        >
                                            View all
                                        </button>
                                    </div>

                                    <div className="space-y-3">
                                        {loading ? (
                                            <p className="py-8 text-center text-sm text-slate-400">
                                                Loading documents...
                                            </p>
                                        ) : filteredDocuments.map((doc) => (
                                            <div
                                                key={doc.id}
                                                className="group flex items-center justify-between rounded-xl border border-slate-100 p-4 transition hover:border-indigo-200 hover:bg-indigo-50/30"
                                            >
                                                <div className="flex items-center gap-4">
                                                    <div className={`rounded-xl p-3 ${doc.color ?? 'bg-slate-100 text-slate-600'}`}>
                                                        <FileText size={21} />
                                                    </div>

                                                    <div>
                                                        <h4 className="text-sm font-semibold text-slate-800">
                                                            {doc.original_name}
                                                        </h4>
                                                        <p className="mt-1 text-xs text-slate-400">
                                                            {doc.mime_type} · {new Date(doc.created_at).toLocaleDateString()}
                                                        </p>
                                                    </div>
                                                </div>

                                                <button className="text-slate-300 hover:text-slate-600">
                                                    <MoreHorizontal size={20} />
                                                </button>
                                                {uploadedFiles.some(file => file.id === doc.id) && (
                                                    <button
                                                        onClick={() => removeFile(doc.id)}
                                                        className="text-slate-400 hover:text-red-500"
                                                        title="Delete document"
                                                    >
                                                        <Trash2 size={18} />
                                                    </button>
                                                )}
                                            </div>
                                        ))}

                                        {!loading && filteredDocuments.length === 0 && (
                                            <p className="py-8 text-center text-sm text-slate-400">
                                                No documents found. Add your first document!
                                            </p>
                                        )}
                                    </div>
                                </div>

                                {/* AI Assistant */}
                                <div className="flex flex-col rounded-2xl bg-gradient-to-br from-indigo-600 to-violet-700 p-6 text-white shadow-lg shadow-indigo-100">
                                    <div className="mb-5 flex items-center gap-2">
                                        <div className="rounded-xl bg-white/15 p-2">
                                            <Sparkles size={20} />
                                        </div>
                                        <span className="text-sm font-semibold">
                                            MindVault AI
                                        </span>
                                    </div>

                                    <h3 className="text-xl font-bold leading-snug">
                                        Explore what you know.
                                    </h3>

                                    <p className="mt-3 text-sm leading-6 text-indigo-100">
                                        Ask questions, connect ideas and discover insights from your saved knowledge.
                                    </p>

                                    <div className="mt-auto pt-8">
                                        <button
                                            onClick={() => setActivePage('AI Chat')}
                                            className="flex w-full items-center justify-center gap-2 rounded-xl bg-white px-4 py-3 text-sm font-semibold text-indigo-700 transition hover:bg-indigo-50"
                                        >
                                            Start a conversation
                                            <ArrowUpRight size={17} />
                                        </button>
                                        <button
                                            onClick={() => setActivePage('Knowledge Graph')}
                                            className="mt-3 flex w-full items-center justify-center gap-2 rounded-xl border border-white/30 px-4 py-3 text-sm font-semibold text-white transition hover:bg-white/10"
                                        >
                                            <Network size={17} />
                                            Explore Knowledge Graph
                                        </button>
                                    </div>
                                </div>

                            </section>

                            <footer className="mt-10 flex items-center gap-2 text-xs text-slate-400">
                                <Clock size={14} />
                                MindVault · Your personal knowledge space
                            </footer>

                        </>
                    )}

                </div>
            </main >
        </div >
    );
}

createRoot(document.getElementById('app')).render(<App />);
