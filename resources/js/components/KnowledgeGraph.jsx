import ForceGraph2D from 'react-force-graph-2d';
import React, { useState, useEffect, useRef, useMemo } from 'react';

export default function KnowledgeGraph() {
    const [pathStart, setPathStart] = useState('');
    const [pathEnd, setPathEnd] = useState('');
    const [connectionPath, setConnectionPath] = useState([]);
    const graphRef = useRef();
    const containerRef = useRef(null);
    const hasFittedRef = useRef(false);
    const [dimensions, setDimensions] = useState({ width: 900, height: 600 });
    const [explorationDepth, setExplorationDepth] = useState(2);
    const [exploredNodes, setExploredNodes] = useState([]);

    const [graphData, setGraphData] = useState({
        nodes: [],
        links: [],
    });

    const [focusNodeId, setFocusNodeId] = useState(null);
    const [selectedNode, setSelectedNode] = useState(null);
    const [hoveredNode, setHoveredNode] = useState(null);
    const [searchTerm, setSearchTerm] = useState('');
    const [filterType, setFilterType] = useState('All');
    const [filterRelationship, setFilterRelationship] = useState('All');
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState(null);

    useEffect(() => {
        fetch('/api/knowledge-graph')
            .then(response => {
                if (!response.ok) {
                    throw new Error('Failed to load knowledge graph');
                }

                return response.json();
            })
            .then(data => {
                setGraphData({
                    nodes: data.nodes,
                    links: data.edges.map(edge => ({
                        ...edge,
                        source: edge.source,
                        target: edge.target,
                    })),
                });
            })
            .catch(error => {
                setError(error.message);
            })
            .finally(() => {
                setLoading(false);
            });
    }, []);

    useEffect(() => {
        if (loading || error || !containerRef.current) {
            return;
        }

        const element = containerRef.current;
        const updateSize = () => {
            const width = Math.max(300, Math.floor(element.clientWidth));
            setDimensions(prev =>
                prev.width === width ? prev : { width, height: 600 }
            );
        };

        updateSize();

        if (typeof ResizeObserver === 'undefined') {
            window.addEventListener('resize', updateSize);
            return () => window.removeEventListener('resize', updateSize);
        }

        const observer = new ResizeObserver(updateSize);
        observer.observe(element);

        return () => observer.disconnect();
    }, [loading, error]);

    const getNodeColor = (type) => {
        const colors = {
            Person: '#60A5FA',
            Organization: '#34D399',
            Technology: '#A78BFA',
            Project: '#FBBF24',
            Skill: '#F472B6',
            Concept: '#FB923C',
        };

        return colors[type] || '#9CA3AF';
    };
    const isConnected = (node, link) => {
        const sourceId = link.source.id ?? link.source;
        const targetId = link.target.id ?? link.target;

        return (
            sourceId === node.id ||
            targetId === node.id
        );
    };
    const handleSearch = () => {
        const foundNode = graphData.nodes.find(node =>
            node.name.toLowerCase().includes(searchTerm.toLowerCase().trim())
        );

        if (!foundNode) {
            alert('Entity not found.');
            return;
        }

        setSelectedNode(foundNode);

        const liveNode =
            filteredGraphData.nodes.find(node => node.id === foundNode.id) || foundNode;

        if (Number.isFinite(liveNode.x) && Number.isFinite(liveNode.y)) {
            graphRef.current?.centerAt(liveNode.x, liveNode.y, 1000);
            graphRef.current?.zoom(2, 1000);
        }
    };

    const filteredNodes = useMemo(() => {
        return graphData.nodes.filter(node =>
            filterType === 'All' || node.type === filterType
        );
    }, [graphData.nodes, filterType]);

    const filteredNodeIds = useMemo(() => {
        return new Set(filteredNodes.map(node => node.id));
    }, [filteredNodes]);

    const filteredLinks = useMemo(() => {
        return graphData.links.filter(link => {
            const sourceId = link.source.id ?? link.source;
            const targetId = link.target.id ?? link.target;

            const matchesRelationship =
                filterRelationship === 'All' ||
                link.label === filterRelationship;

            return (
                matchesRelationship &&
                filteredNodeIds.has(sourceId) &&
                filteredNodeIds.has(targetId)
            );
        });
    }, [graphData.links, filteredNodeIds, filterRelationship]);

    const filteredGraphData = useMemo(() => {
        const cloneGraph = (nodes, links) => ({
            nodes: nodes.map(node => ({
                ...node,
                fx: undefined,
                fy: undefined,
            })),
            links: links.map(link => ({
                ...link,
                source: link.source?.id ?? link.source,
                target: link.target?.id ?? link.target,
            })),
        });

        if (!focusNodeId) {
            return cloneGraph(filteredNodes, filteredLinks);
        }

        const connectedIds = new Set([focusNodeId]);

        filteredLinks.forEach(link => {
            const sourceId = link.source.id ?? link.source;
            const targetId = link.target.id ?? link.target;

            if (sourceId === focusNodeId) {
                connectedIds.add(targetId);
            }

            if (targetId === focusNodeId) {
                connectedIds.add(sourceId);
            }
        });

        return cloneGraph(
            filteredNodes.filter(node => connectedIds.has(node.id)),
            filteredLinks.filter(link => {
                const sourceId = link.source.id ?? link.source;
                const targetId = link.target.id ?? link.target;

                return connectedIds.has(sourceId) &&
                    connectedIds.has(targetId);
            })
        );
    }, [filteredNodes, filteredLinks, focusNodeId]);

    // Improve graph spacing and refit whenever the filtered graph changes.
    useEffect(() => {
        hasFittedRef.current = false;

        if (!filteredGraphData.nodes.length || !graphRef.current) {
            return;
        }

        const graph = graphRef.current;

        graph.d3Force('charge')?.strength(-450);
        graph.d3Force('link')?.distance(150);

        graph.d3ReheatSimulation?.();
    }, [filteredGraphData]);

    const relationshipTypes = [
        ...new Set(graphData.links.map(link => link.label))
    ].filter(Boolean);

    const graphStats = {
        entities: filteredGraphData.nodes.length,
        relationships: filteredGraphData.links.length,
        people: filteredGraphData.nodes.filter(node => node.type === 'Person').length,
        technologies: filteredGraphData.nodes.filter(node => node.type === 'Technology').length,
        organizations: filteredGraphData.nodes.filter(node => node.type === 'Organization').length,
    };

    if (loading) {
        return <p className="p-6 text-gray-500">Loading knowledge graph...</p>;
    }

    if (error) {
        return <p className="p-6 text-red-500">{error}</p>;
    }

    {/*  BFS search function*/ }

    const handleFindPath = () => {
        if (!pathStart || !pathEnd) {
            alert('Please select both entities.');
            return;
        }

        if (pathStart === pathEnd) {
            setConnectionPath([
                graphData.nodes.find(node => String(node.id) === pathStart)
            ]);
            return;
        }

        const queue = [[pathStart]];
        const visited = new Set([pathStart]);
        let foundPath = null;

        while (queue.length > 0) {
            const currentPath = queue.shift();
            const currentId = currentPath[currentPath.length - 1];

            const connectedLinks = graphData.links.filter(link => {
                const sourceId = String(link.source.id ?? link.source);
                const targetId = String(link.target.id ?? link.target);

                return sourceId === currentId || targetId === currentId;
            });

            for (const link of connectedLinks) {
                const sourceId = String(link.source.id ?? link.source);
                const targetId = String(link.target.id ?? link.target);

                const nextId =
                    sourceId === currentId ? targetId : sourceId;

                if (visited.has(nextId)) {
                    continue;
                }

                const nextPath = [...currentPath, nextId];

                if (nextId === pathEnd) {
                    foundPath = nextPath;
                    break;
                }

                visited.add(nextId);
                queue.push(nextPath);
            }

            if (foundPath) {
                break;
            }
        }

        if (!foundPath) {
            setConnectionPath([]);
            alert('No connection path found between these entities.');
            return;
        }

        const pathNodes = foundPath.map(id =>
            graphData.nodes.find(node => String(node.id) === id)
        );

        setConnectionPath(pathNodes);
    };

    const handleExploreConnections = () => {
        if (!selectedNode) {
            alert('Please select an entity first.');
            return;
        }

        const visited = new Set([selectedNode.id]);
        let currentLevel = new Set([selectedNode.id]);

        for (let depth = 0; depth < explorationDepth; depth++) {
            const nextLevel = new Set();

            graphData.links.forEach(link => {
                const sourceId = link.source.id ?? link.source;
                const targetId = link.target.id ?? link.target;

                if (currentLevel.has(sourceId) && !visited.has(targetId)) {
                    nextLevel.add(targetId);
                }

                if (currentLevel.has(targetId) && !visited.has(sourceId)) {
                    nextLevel.add(sourceId);
                }
            });

            nextLevel.forEach(id => visited.add(id));
            currentLevel = nextLevel;
        }

        const nodes = graphData.nodes.filter(node =>
            visited.has(node.id)
        );

        setExploredNodes(nodes);
    };

    return (
        <>
            <div className="mb-4 grid grid-cols-2 gap-4 md:grid-cols-5">
                {[
                    { label: 'Entities', value: graphStats.entities },
                    { label: 'Relationships', value: graphStats.relationships },
                    { label: 'People', value: graphStats.people },
                    { label: 'Technologies', value: graphStats.technologies },
                    { label: 'Organizations', value: graphStats.organizations },
                ].map(stat => (
                    <div
                        key={stat.label}
                        className="rounded-xl border border-gray-200 bg-white p-4"
                    >
                        <p className="text-sm text-gray-500">{stat.label}</p>
                        <p className="mt-1 text-2xl font-bold text-indigo-600">
                            {stat.value}
                        </p>
                    </div>
                ))}
            </div>

            <div className="flex flex-col gap-4 lg:flex-row">
                <div className="min-w-0 flex-1 overflow-hidden rounded-2xl border border-gray-200 bg-white">
                    <div className="flex gap-2 border-b border-gray-200 p-4">
                        <select
                            value={filterType}
                            onChange={event => setFilterType(event.target.value)}
                            className="rounded-lg border border-gray-300 px-3 py-2 text-sm"
                        >
                            <option value="All">All Entities</option>
                            <option value="Person">People</option>
                            <option value="Organization">Organizations</option>
                            <option value="Technology">Technologies</option>
                            <option value="Project">Projects</option>
                            <option value="Skill">Skills</option>
                            <option value="Concept">Concepts</option>
                        </select>
                        <select
                            value={filterRelationship}
                            onChange={event => setFilterRelationship(event.target.value)}
                            className="rounded-lg border border-gray-300 px-3 py-2 text-sm"
                        >
                            <option value="All">All Relationships</option>

                            {relationshipTypes.map(type => (
                                <option key={type} value={type}>
                                    {type}
                                </option>
                            ))}
                        </select>
                        <input
                            type="text"
                            value={searchTerm}
                            onChange={event => setSearchTerm(event.target.value)}
                            onKeyDown={event => {
                                if (event.key === 'Enter') {
                                    handleSearch();
                                }
                            }}
                            placeholder="Search people, companies, technologies..."
                            className="min-w-0 flex-1 rounded-lg border border-gray-300 px-4 py-2 text-sm outline-none focus:border-indigo-500"
                        />

                        <button
                            onClick={handleSearch}
                            className="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700"
                        >
                            Search
                        </button>
                    </div>
                    {/* Connection Path Finder */}
                    <div className="mb-5 rounded-2xl border border-gray-200 bg-white p-5">
                        <h2 className="mb-4 text-lg font-semibold">
                            Connection Path Finder
                        </h2>

                        <div className="flex flex-col gap-3 md:flex-row">
                            <select
                                value={pathStart}
                                onChange={e => setPathStart(e.target.value)}
                                className="w-full rounded-lg border border-gray-300 p-3"
                            >
                                <option value="">Select starting entity</option>

                                {graphData.nodes.map(node => (
                                    <option key={node.id} value={node.id}>
                                        {node.name}
                                    </option>
                                ))}
                            </select>

                            <select
                                value={pathEnd}
                                onChange={e => setPathEnd(e.target.value)}
                                className="w-full rounded-lg border border-gray-300 p-3"
                            >
                                <option value="">Select target entity</option>

                                {graphData.nodes.map(node => (
                                    <option key={node.id} value={node.id}>
                                        {node.name}
                                    </option>
                                ))}
                            </select>

                            <button
                                onClick={handleFindPath}
                                className="rounded-lg bg-indigo-600 px-4 py-2 text-white hover:bg-indigo-700"
                            >
                                Find Path
                            </button>

                            <button
                                onClick={() => {
                                    setConnectionPath([]);
                                    setPathStart('');
                                    setPathEnd('');
                                }}
                                className="rounded-lg bg-gray-200 px-4 py-2 hover:bg-gray-300"
                            >
                                Clear
                            </button>

                            {connectionPath.length > 0 && (
                                <div className="mt-5 rounded-xl bg-indigo-50 p-4">
                                    <h3 className="mb-3 font-semibold text-indigo-800">
                                        Connection Found
                                    </h3>

                                    <div className="flex flex-wrap items-center gap-2">
                                        {connectionPath.map((node, index) => (
                                            <React.Fragment key={node.id}>
                                                <button
                                                    onClick={() => setSelectedNode(node)}
                                                    className="rounded-lg bg-white px-3 py-2 text-sm font-medium text-indigo-700 hover:bg-indigo-100"
                                                >
                                                    {node.name}
                                                </button>

                                                {index < connectionPath.length - 1 && (
                                                    <span className="text-indigo-500">→</span>
                                                )}
                                            </React.Fragment>
                                        ))}
                                    </div>

                                    <p className="mt-3 text-sm text-gray-600">
                                        {connectionPath.length - 1} relationship steps
                                    </p>
                                </div>
                            )}
                        </div>
                    </div>
                    <div className="mb-5 rounded-2xl border border-gray-200 bg-white p-5">
                        <h2 className="mb-4 text-lg font-semibold">
                            Explore Connections
                        </h2>

                        <div className="flex flex-wrap items-center gap-3">
                            <label className="text-sm font-medium">
                                Relationship Depth
                            </label>

                            <select
                                value={explorationDepth}
                                onChange={e => setExplorationDepth(Number(e.target.value))}
                                className="rounded-lg border border-gray-300 p-2"
                            >
                                <option value={1}>1 Hop</option>
                                <option value={2}>2 Hops</option>
                                <option value={3}>3 Hops</option>
                                <option value={4}>4 Hops</option>
                            </select>

                            <button
                                onClick={handleExploreConnections}
                                className="rounded-lg bg-indigo-600 px-4 py-2 text-white hover:bg-indigo-700"
                            >
                                Explore
                            </button>

                            <button
                                onClick={() => setExploredNodes([])}
                                className="rounded-lg bg-gray-200 px-4 py-2 hover:bg-gray-300"
                            >
                                Clear Exploration
                            </button>
                        </div>

                        {exploredNodes.length > 0 && (
                            <p className="mt-3 text-sm text-gray-600">
                                Found {exploredNodes.length} entities within {explorationDepth} hops.
                            </p>
                        )}
                    </div>
                    <div ref={containerRef} className="w-full overflow-hidden">
                    <ForceGraph2D
                        enableNodeDrag={false}
                        cooldownTicks={120}
                        onNodeHover={node => setHoveredNode(node || null)}

                        linkColor={link => {
                            if (connectionPath.length > 1) {
                                const pathIds = connectionPath.map(node => node.id);

                                const sourceId = link.source.id ?? link.source;
                                const targetId = link.target.id ?? link.target;

                                const isPathLink = pathIds.some((id, index) =>
                                    index < pathIds.length - 1 &&
                                    (
                                        (id === sourceId && pathIds[index + 1] === targetId) ||
                                        (id === targetId && pathIds[index + 1] === sourceId)
                                    )
                                );

                                return isPathLink ? '#EF4444' : '#D1D5DB';
                            }

                            if (!hoveredNode) return '#9CA3AF';

                            return isConnected(hoveredNode, link)
                                ? '#4F46E5'
                                : 'rgba(156, 163, 175, 0.12)';
                        }}

                        linkWidth={link => {
                            if (connectionPath.length > 1) {
                                const pathIds = connectionPath.map(node => node.id);

                                const sourceId = link.source.id ?? link.source;
                                const targetId = link.target.id ?? link.target;

                                const isPathLink = pathIds.some((id, index) =>
                                    index < pathIds.length - 1 &&
                                    (
                                        (id === sourceId && pathIds[index + 1] === targetId) ||
                                        (id === targetId && pathIds[index + 1] === sourceId)
                                    )
                                );

                                return isPathLink ? 4 : 0.5;
                            }

                            if (!hoveredNode) return 1.5;

                            return isConnected(hoveredNode, link) ? 3 : 0.5;
                        }}

                        ref={graphRef}
                        graphData={filteredGraphData}
                        width={dimensions.width}
                        height={dimensions.height}
                        backgroundColor="#FFFFFF"
                        nodeLabel="name"
                        nodeColor={node => getNodeColor(node.type)}
                        nodeRelSize={7}
                        linkLabel="label"
                        linkDirectionalArrowLength={6}
                        linkDirectionalArrowRelPos={1}
                        onNodeClick={node => {
                            setSelectedNode(node);

                            const liveNode =
                                filteredGraphData.nodes.find(item => item.id === node.id) || node;

                            if (Number.isFinite(liveNode.x) && Number.isFinite(liveNode.y)) {
                                graphRef.current?.centerAt(liveNode.x, liveNode.y, 800);
                                graphRef.current?.zoom(2, 800);
                            }
                        }}
                        onEngineStop={() => {
                            const graph = graphRef.current;

                            if (!graph || typeof graph.graphData !== 'function') {
                                return;
                            }

                            const nodes = graph.graphData()?.nodes;

                            if (!Array.isArray(nodes) || nodes.length === 0) {
                                return;
                            }

                            nodes.forEach(node => {
                                if (Number.isFinite(node.x) && Number.isFinite(node.y)) {
                                    node.fx = node.x;
                                    node.fy = node.y;
                                }
                            });

                            if (!hasFittedRef.current) {
                                hasFittedRef.current = true;
                                graph.zoomToFit?.(400, 60);
                            }
                        }}
                        nodeCanvasObject={(node, ctx, globalScale) => {
                            if (!Number.isFinite(node.x) || !Number.isFinite(node.y)) {
                                return;
                            }

                            const label = node.name;
                            const fontSize = 12 / globalScale;
                            const nodeSize = 6;

                            // Find unique connected entities in the visible graph
                            const connectedIds = new Set();

                            filteredGraphData.links.forEach(link => {
                                const sourceId = link.source.id ?? link.source;
                                const targetId = link.target.id ?? link.target;

                                if (sourceId === node.id) {
                                    connectedIds.add(targetId);
                                }

                                if (targetId === node.id) {
                                    connectedIds.add(sourceId);
                                }
                            });

                            const connectionCount = connectedIds.size;

                            const isExplored = exploredNodes.some(
                                exploredNode => exploredNode.id === node.id
                            );

                            const isHighlighted =
                                (!hoveredNode && exploredNodes.length === 0) ||
                                isExplored ||
                                (
                                    hoveredNode &&
                                    (
                                        node.id === hoveredNode.id ||
                                        filteredGraphData.links.some(link =>
                                            isConnected(hoveredNode, link) &&
                                            (
                                                (link.source.id ?? link.source) === node.id ||
                                                (link.target.id ?? link.target) === node.id
                                            )
                                        )
                                    )
                                );

                            // Draw node
                            ctx.globalAlpha = isHighlighted ? 1 : 0.15;

                            ctx.beginPath();
                            ctx.arc(
                                node.x,
                                node.y,
                                nodeSize,
                                0,
                                2 * Math.PI
                            );

                            ctx.fillStyle = getNodeColor(node.type);
                            ctx.fill();

                            ctx.globalAlpha = 1;

                            if (!isHighlighted) {
                                return;
                            }

                            // Draw label background
                            ctx.font = `${fontSize}px Sans-Serif`;

                            const textWidth = ctx.measureText(label).width;
                            const padding = 3 / globalScale;

                            ctx.fillStyle = 'rgba(255,255,255,0.9)';

                            ctx.fillRect(
                                node.x - textWidth / 2 - padding,
                                node.y + 9,
                                textWidth + padding * 2,
                                fontSize + padding * 2
                            );

                            // Draw label
                            ctx.textAlign = 'center';
                            ctx.textBaseline = 'top';
                            ctx.fillStyle = '#374151';

                            ctx.fillText(
                                label,
                                node.x,
                                node.y + 9 + padding
                            );

                            // Draw connection count badge
                            const badgeText = String(connectionCount);
                            const badgeFontSize = 10 / globalScale;
                            const badgePadding = 4 / globalScale;

                            ctx.font = `bold ${badgeFontSize}px Sans-Serif`;

                            const badgeWidth =
                                ctx.measureText(badgeText).width + badgePadding * 2;

                            const badgeHeight = badgeFontSize + badgePadding * 2;

                            const badgeX = node.x + nodeSize;
                            const badgeY = node.y - nodeSize - badgeHeight / 2;

                            ctx.fillStyle = '#4F46E5';

                            ctx.beginPath();
                            ctx.roundRect(
                                badgeX,
                                badgeY,
                                badgeWidth,
                                badgeHeight,
                                4 / globalScale
                            );
                            ctx.fill();

                            ctx.fillStyle = '#FFFFFF';
                            ctx.textAlign = 'center';
                            ctx.textBaseline = 'middle';

                            ctx.fillText(
                                badgeText,
                                badgeX + badgeWidth / 2,
                                badgeY + badgeHeight / 2
                            );
                        }}
                    />
                    </div>
                </div>

                <div className="w-full rounded-2xl border border-gray-200 bg-white p-5 lg:w-80">
                    <h2 className="mb-4 text-lg font-semibold">
                        Entity Details
                    </h2>

                    {selectedNode ? (
                        <>
                            <div className="mb-4 flex flex-wrap gap-2">
                                <button
                                    onClick={() => setFocusNodeId(selectedNode.id)}
                                    className="rounded-lg bg-indigo-600 px-4 py-2 text-white hover:bg-indigo-700"
                                >
                                    Focus on Connections
                                </button>

                                <button
                                    onClick={() => setFocusNodeId(null)}
                                    className="rounded-lg bg-gray-200 px-4 py-2 text-gray-800 hover:bg-gray-300"
                                >
                                    Reset Graph
                                </button>
                            </div>

                            <h3 className="text-xl font-bold">
                                {selectedNode.name}
                            </h3>

                            <p className="mt-2 text-sm text-indigo-600">
                                {selectedNode.type}
                            </p>

                            <p className="mt-4 text-sm text-gray-600">
                                {selectedNode.description || 'No description available.'}
                            </p>

                            <h4 className="mt-6 font-semibold">
                                Connected Entities
                            </h4>

                            {graphData.links
                                .filter(link =>
                                    (link.source.id ?? link.source) === selectedNode.id ||
                                    (link.target.id ?? link.target) === selectedNode.id
                                )
                                .map(link => {
                                    const sourceId = link.source.id ?? link.source;
                                    const targetId = link.target.id ?? link.target;

                                    const connectedNode = graphData.nodes.find(node =>
                                        node.id === (
                                            sourceId === selectedNode.id
                                                ? targetId
                                                : sourceId
                                        )
                                    );

                                    if (!connectedNode) return null;

                                    return (

                                        <button
                                            key={link.id}
                                            onClick={() => {
                                                setSelectedNode(connectedNode);

                                                const liveNode =
                                                    filteredGraphData.nodes.find(
                                                        item => item.id === connectedNode.id
                                                    ) || connectedNode;

                                                if (
                                                    Number.isFinite(liveNode.x) &&
                                                    Number.isFinite(liveNode.y)
                                                ) {
                                                    graphRef.current?.centerAt(
                                                        liveNode.x,
                                                        liveNode.y,
                                                        800
                                                    );

                                                    graphRef.current?.zoom(2, 800);
                                                }
                                            }}
                                            className="mt-2 w-full rounded-lg bg-indigo-50 p-3 text-left transition hover:bg-indigo-100"
                                        >
                                            <p className="text-sm font-medium text-indigo-700">
                                                {connectedNode.name}
                                            </p>

                                            <p className="mt-1 text-xs text-gray-500">
                                                {sourceId === selectedNode.id
                                                    ? `→ ${link.label}`
                                                    : `← ${link.label}`}
                                            </p>
                                        </button>
                                    );
                                })}

                            <h4 className="mt-6 font-semibold">
                                Source Documents
                            </h4>

                            {selectedNode.documents?.length > 0 ? (
                                <ul className="mt-2 space-y-2">
                                    {selectedNode.documents.map(document => (
                                        <li
                                            key={document.id}
                                            className="rounded-lg bg-gray-50 p-3 text-sm"
                                        >
                                            {document.name}
                                        </li>
                                    ))}
                                </ul>
                            ) : (
                                <p className="mt-2 text-sm text-gray-500">
                                    No source documents found.
                                </p>
                            )}
                        </>
                    ) : (
                        <p className="text-sm text-gray-500">
                            Select a node to explore its details.
                        </p>
                    )}
                </div>
            </div>

        </>

    );
};
